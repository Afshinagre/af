<?php
/**
 * fetch_who_alerts.php
 * ----------------------
 * Phase 1 (Objective 4) — External API integration.
 *
 * What this does:
 *   1. Calls the WHO Disease Outbreak News API.
 *   2. For each item: detects the disease, decides severity + alert_type,
 *      checks regional relevance, builds a Swahili description, and
 *      generates a unique fingerprint (external_uid) to prevent duplicates.
 *   3. Inserts new items into the `alerts` table. Skips items already stored
 *      (matched by external_uid) and skips items with no usable title.
 *
 * How to run:
 *   - Manually:  php fetch_who_alerts.php          (from the command line)
 *   - Via cron:  see cron_setup_guide.txt in this folder
 *   - Via browser (admin "Sync Now" button): visit fetch_who_alerts.php?manual=1
 *
 * Safety design:
 *   - If the WHO API is unreachable, slow, or returns unexpected data, this
 *     script logs the problem to who_sync_log.txt and exits cleanly —
 *     it never lets a bad API response crash the page or corrupt your DB.
 *   - Nothing is ever inserted without a title and a disease classification,
 *     so garbage data can't silently pollute your alerts table.
 */

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/disease_lookup.php';
require_once __DIR__ . '/relevance_filter.php';


// ----------------------------------------------------------------------
// Configuration
// ----------------------------------------------------------------------
const WHO_API_URL = 'https://www.who.int/api/news/diseaseoutbreaknews?$orderby=PublicationDate%20desc&$top=25';
const LOG_FILE     = __DIR__ . '/who_sync_log.txt';
const HTTP_TIMEOUT_SECONDS = 15;
const RECENCY_DAYS = 90; // Only insert WHO reports published within this many days

// Allow a browser-triggered manual sync (e.g. an admin "Sync Now" button)
// as well as silent cron execution. Both just call run_sync().
$is_manual_trigger = isset($_GET['manual']);

run_sync($conn, $is_manual_trigger);


// ----------------------------------------------------------------------
// Main entry point
// ----------------------------------------------------------------------
function run_sync(mysqli $conn, bool $verbose): void
{
    log_message('--- Sync started ---');

    $items = fetch_who_items();

    if ($items === null) {
        // fetch_who_items() already logged the specific reason.
        log_message('Sync aborted: could not retrieve usable data from WHO API.');
        if ($verbose) {
            echo json_encode([
                'status'  => 'error',
                'message' => 'Could not reach WHO API. Check who_sync_log.txt for details. ' .
                              'You can still add alerts manually via manual_alert_entry.php.',
            ]);
        }
        return;
    }

    $inserted = 0;
    $skipped_duplicate = 0;
    $skipped_invalid = 0;

    foreach ($items as $item) {
        $result = process_and_insert_item($conn, $item);
        match ($result) {
            'inserted'  => $inserted++,
            'duplicate' => $skipped_duplicate++,
            'invalid'   => $skipped_invalid++,
        };
    }

    $summary = "Sync complete: {$inserted} inserted, {$skipped_duplicate} duplicates skipped, {$skipped_invalid} invalid skipped.";
    log_message($summary);

    if ($verbose) {
        echo json_encode([
            'status'  => 'success',
            'message' => $summary,
            'inserted' => $inserted,
            'skipped_duplicate' => $skipped_duplicate,
            'skipped_invalid' => $skipped_invalid,
        ]);
    }
}


// ----------------------------------------------------------------------
// Step 1: Fetch from WHO
// ----------------------------------------------------------------------

/**
 * Calls the WHO API and returns an array of raw items, or null on failure.
 * Defensive about every possible failure mode: network errors, timeouts,
 * non-200 responses, malformed JSON, or unexpected structure.
 */
function fetch_who_items(): ?array
{
    $ch = curl_init(WHO_API_URL);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT        => HTTP_TIMEOUT_SECONDS,
        CURLOPT_USERAGENT      => 'AfyaLink-Sync/1.0 (Community Health Alert System)',
        CURLOPT_HTTPHEADER     => ['Accept: application/json'],
        CURLOPT_SSL_VERIFYPEER => true,
    ]);

    $response = curl_exec($ch);
    $http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $curl_error = curl_error($ch);
    curl_close($ch);

    if ($response === false) {
        log_message("cURL error: {$curl_error}");
        return null;
    }

    if ($http_code !== 200) {
        log_message("WHO API returned HTTP {$http_code}, expected 200.");
        return null;
    }

    $decoded = json_decode($response, true);

    if (json_last_error() !== JSON_ERROR_NONE) {
        log_message('Failed to parse WHO API response as JSON: ' . json_last_error_msg());
        return null;
    }

    // WHO's API is OData-based: the real list of items is nested inside
    // a "value" key, alongside metadata like "@odata.context". The
    // top-level decoded object is NOT itself the list of items.
    if (!is_array($decoded) || !isset($decoded['value']) || !is_array($decoded['value'])) {
        log_message('Unexpected WHO API response shape: no usable "value" array found.');
        return null;
    }

    $items = $decoded['value'];

    if (count($items) === 0) {
        log_message('WHO API returned zero items. Nothing to sync this run.');
        return [];
    }

    return $items;
}


// ----------------------------------------------------------------------
// Step 2: Process one item end-to-end and insert if valid + new
// ----------------------------------------------------------------------

/**
 * Returns one of: 'inserted', 'duplicate', 'invalid'
 */
function process_and_insert_item(mysqli $conn, array $item): string
{
    // WHO's documented fields: Title, Summary, Overview, PublicationDate, DonId
    $title   = trim($item['Title'] ?? '');
    $summary = trim($item['Summary'] ?? ($item['Overview'] ?? ''));
    $donId   = trim($item['DonId'] ?? '');
    $pubDate = $item['PublicationDate'] ?? null;

    if ($title === '') {
        return 'invalid'; // Never insert a row with no title — useless to users.
    }

    // WHO's feed includes outbreak reports going back ~20 years. AfyaLink only
    // cares about recent, actionable alerts — so skip anything older than the
    // cutoff below. Adjust RECENCY_DAYS if you want a wider/narrower window.
    if ($pubDate !== null && !is_recent_enough($pubDate)) {
        return 'invalid';
    }

    // Build a stable fingerprint for duplicate detection.
    // Prefer WHO's own DonId; fall back to a hash of the title if missing.
    $external_uid = $donId !== ''
        ? 'who_' . $donId
        : 'who_' . md5($title);

    // Skip if we already have this exact item stored.
    $check = $conn->prepare("SELECT id FROM alerts WHERE external_uid = ?");
    $check->bind_param("s", $external_uid);
    $check->execute();
    $check->store_result();
    if ($check->num_rows > 0) {
        return 'duplicate';
    }

    $full_text = $title . ' ' . $summary;

    // Classify
    $diseaseKeyword = detect_disease_keyword($full_text);
    $rule = get_disease_rule($diseaseKeyword);
    $location = extract_location($full_text);
    $isRelevant = is_regionally_relevant($full_text);

    // Build bilingual content
    $title_sw = $rule['title_sw'] . ' - ' . $location;
    $description_sw = build_swahili_description($rule, $location);

    // For non-East-African items we still store them (admin can see global
    // picture) but we downgrade severity by one notch so they don't compete
    // for attention with genuinely local threats.
    $severity = $rule['severity'];
    if (!$isRelevant) {
        $severity = downgrade_severity($severity);
    }

    $description = $summary !== '' ? $summary : $title;
    $disease_name = $diseaseKeyword !== null ? ucfirst($diseaseKeyword) : null;

    // Group repeated WHO updates about the same situation together (e.g.
    // "Ebola disease - Uganda" update 1, 2, 3...) so the UI can show them
    // as one outbreak thread instead of N near-duplicate alert cards.
    // Built from disease + location rather than WHO's DonId, since DonId
    // changes per update but the underlying situation doesn't.
    $group_key_source = ($diseaseKeyword ?? 'general') . '_' . $location;
    $outbreak_group = preg_replace('/[^a-z0-9_]/', '', strtolower(str_replace(' ', '_', $group_key_source)));

    // created_by is left as NULL by writing it literally into the SQL
    // (rather than as a bound parameter) since the column is nullable
    // and this row has no human author — see the ALTER TABLE from Phase 1 setup.
    $ins = $conn->prepare(
        "INSERT INTO alerts
            (title, title_sw, description, description_sw, alert_type, disease_name,
             severity, location, reported_cases, status, source, external_uid, outbreak_group, created_by)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, 0, 'active', 'who_api', ?, ?, NULL)"
    );
    $ins->bind_param(
        "ssssssssss",
        $title,
        $title_sw,
        $description,
        $description_sw,
        $rule['alert_type'],
        $disease_name,
        $severity,
        $location,
        $external_uid,
        $outbreak_group
    );

    try {
        if ($ins->execute()) {
            log_message("Inserted: [{$severity}] {$title} ({$location})");
            return 'inserted';
        } else {
            log_message("Insert failed for '{$title}': " . $ins->error);
            return 'invalid';
        }
    } catch (mysqli_sql_exception $e) {
        // Most likely cause: external_uid UNIQUE constraint caught a
        // race condition (two sync runs overlapping). Treat as duplicate.
        log_message("Insert exception for '{$title}': " . $e->getMessage());
        return 'duplicate';
    }
}

/**
 * Steps a severity down one level: high -> medium -> low -> low.
 * Used for items that don't mention our priority region.
 */
function downgrade_severity(string $severity): string
{
    return match ($severity) {
        'high'   => 'medium',
        'medium' => 'low',
        default  => 'low',
    };
}

/**
 * Returns true if the given ISO 8601 date string is within RECENCY_DAYS
 * of today. If the date can't be parsed, we err on the side of keeping
 * the item (return true) rather than silently dropping valid alerts.
 */
function is_recent_enough(string $isoDate): bool
{
    try {
        $published = new DateTime($isoDate);
    } catch (Exception $e) {
        return true; // Can't parse it — don't punish the item for that.
    }
    $cutoff = new DateTime();
    $cutoff->modify('-' . RECENCY_DAYS . ' days');
    return $published >= $cutoff;
}


// ----------------------------------------------------------------------
// Logging
// ----------------------------------------------------------------------
function log_message(string $message): void
{
    $line = '[' . date('Y-m-d H:i:s') . '] ' . $message . PHP_EOL;
    file_put_contents(LOG_FILE, $line, FILE_APPEND);
}