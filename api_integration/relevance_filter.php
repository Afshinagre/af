<?php
/**
 * relevance_filter.php
 * ---------------------
 * Decides whether a fetched item is geographically relevant enough to
 * surface prominently to AfyaLink users. Everything is still stored
 * (for admin visibility / completeness), but only relevant items get
 * marked high-priority for display/notification purposes.
 */


const PRIORITY_COUNTRIES = [
    'tanzania', 'kenya', 'uganda', 'rwanda', 'burundi',
    'democratic republic of the congo', 'dr congo', 'drc',
    'mozambique', 'malawi', 'zambia', 'south sudan',
    'somalia', 'ethiopia', 'comoros', 'madagascar',
];

/**
 * Returns true if the given text mentions Tanzania or a neighboring/
 * East African country considered relevant to AfyaLink's audience.
 */
function is_regionally_relevant(string $text): bool
{
    $text = mb_strtolower($text);
    foreach (PRIORITY_COUNTRIES as $country) {
        if (str_contains($text, $country)) {
            return true;
        }
    }
    return false;
}

/**
 * Extracts a readable location string from text by finding which
 * priority country was mentioned. Falls back to 'Unspecified region'.
 */
function extract_location(string $text): string
{
    $text_lower = mb_strtolower($text);
    foreach (PRIORITY_COUNTRIES as $country) {
        if (str_contains($text_lower, $country)) {
            // Return a nicely-capitalized version
            return mb_convert_case($country, MB_CASE_TITLE);
        }
    }
    return 'Unspecified region';
}