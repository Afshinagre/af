<?php
/**
 * disease_lookup.php
 * -------------------
 * Central reference used by fetch_who_alerts.php and the manual-entry fallback.
 *
 * Three jobs:
 *   1. Map free-text disease mentions -> a severity level
 *   2. Map free-text disease mentions -> your 'alert_type' enum bucket
 *   3. Provide a Swahili title/description template per disease, so every
 *      alert can be shown bilingually without needing a live translation API.
 *
 * To add a new disease: add one entry to DISEASE_RULES. Everything else
 * (severity sorting, bilingual display, type bucketing) picks it up automatically.
 */
const DISEASE_RULES = [
    'cholera' => [
        'severity'     => 'high',
        'alert_type'   => 'outbreak',
        'title_sw'     => 'Mlipuko wa Kipindupindu',
        'desc_sw_tpl'  => 'Imethibitishwa kuwepo mlipuko wa ugonjwa wa kipindupindu eneo la %s. Wananchi wanashauriwa kunywa maji safi na salama, kuosha mikono kwa sabuni, na kufuata maelekezo ya wataalamu wa afya.',
    ],
    'ebola' => [
        'severity'     => 'high',
        'alert_type'   => 'outbreak',
        'title_sw'     => 'Mlipuko wa Ebola',
        'desc_sw_tpl'  => 'Tahadhari: mlipuko wa ugonjwa wa Ebola umeripotiwa eneo la %s. Epuka kugusana na maji ya mwili wa watu wagonjwa na wafu, na ripoti dalili zozote za homa kali kwa kituo cha afya kilicho karibu.',
    ],
    'marburg' => [
        'severity'     => 'high',
        'alert_type'   => 'outbreak',
        'title_sw'     => 'Mlipuko wa Marburg',
        'desc_sw_tpl'  => 'Tahadhari: mlipuko wa ugonjwa wa virusi vya Marburg umeripotiwa eneo la %s. Fuata maelekezo ya wataalamu wa afya na ripoti dalili za homa kali mara moja.',
    ],
    'measles' => [
        'severity'     => 'medium',
        'alert_type'   => 'outbreak',
        'title_sw'     => 'Mlipuko wa Surua',
        'desc_sw_tpl'  => 'Kumekuwa na ongezeko la visa vya ugonjwa wa surua eneo la %s. Wazazi wanashauriwa kuhakikisha watoto wamepata chanjo ya surua.',
    ],
    'polio' => [
        'severity'     => 'medium',
        'alert_type'   => 'outbreak',
        'title_sw'     => 'Tahadhari ya Polio',
        'desc_sw_tpl'  => 'Visa vya polio vimeripotiwa eneo la %s. Chanjo ya polio kwa watoto inashauriwa sana.',
    ],
    'malaria' => [
        'severity'     => 'medium',
        'alert_type'   => 'malaria',
        'title_sw'     => 'Tahadhari ya Malaria',
        'desc_sw_tpl'  => 'Ongezeko la visa vya malaria limeripotiwa eneo la %s. Tumia neti zenye dawa wakati wa kulala na epuka maeneo yenye mbu.',
    ],
    'mpox' => [
        'severity'     => 'medium',
        'alert_type'   => 'outbreak',
        'title_sw'     => 'Tahadhari ya Mpox',
        'desc_sw_tpl'  => 'Visa vya ugonjwa wa Mpox vimeripotiwa eneo la %s. Epuka kugusana na watu walio na vipele vya ngozi visivyo vya kawaida.',
    ],
    'monkeypox' => [ // alias of mpox, in case the source still uses the old name
        'severity'     => 'medium',
        'alert_type'   => 'outbreak',
        'title_sw'     => 'Tahadhari ya Mpox',
        'desc_sw_tpl'  => 'Visa vya ugonjwa wa Mpox vimeripotiwa eneo la %s. Epuka kugusana na watu walio na vipele vya ngozi visivyo vya kawaida.',
    ],
    'cvdpv' => [
        'severity'     => 'medium',
        'alert_type'   => 'vaccination',
        'title_sw'     => 'Tahadhari ya Polio (cVDPV)',
        'desc_sw_tpl'  => 'Aina ya polio kutoka kwenye chanjo (cVDPV) imeripotiwa eneo la %s. Chanjo ya kawaida ya polio inashauriwa.',
    ],
    'influenza' => [
        'severity'     => 'low',
        'alert_type'   => 'outbreak',
        'title_sw'     => 'Tahadhari ya Homa ya Mafua',
        'desc_sw_tpl'  => 'Ongezeko la visa vya homa ya mafua limeripotiwa eneo la %s. Wagonjwa wanashauriwa kupumzika na kuepuka mikutano ya watu wengi.',
    ],
    'dengue' => [
        'severity'     => 'medium',
        'alert_type'   => 'outbreak',
        'title_sw'     => 'Tahadhari ya Dengue',
        'desc_sw_tpl'  => 'Visa vya ugonjwa wa dengue vimeripotiwa eneo la %s. Epuka maji yaliyotuama yanayozalisha mbu.',
    ],
];

/** Fallback used when no keyword in DISEASE_RULES matches the text. */
const DEFAULT_RULE = [
    'severity'    => 'low',
    'alert_type'  => 'other',
    'title_sw'    => 'Taarifa ya Afya',
    'desc_sw_tpl' => 'Taarifa ya afya imepokelewa kuhusu eneo la %s. Tafadhali wasiliana na kituo cha afya cha karibu kwa maelezo zaidi.',
];

/**
 * Scans free text (title + summary from WHO) for a known disease keyword.
 * Returns the matched disease key (e.g. 'cholera') or null if nothing matches.
 */
function detect_disease_keyword(string $text): ?string
{
    $text = mb_strtolower($text);
    foreach (array_keys(DISEASE_RULES) as $keyword) {
        if (str_contains($text, $keyword)) {
            return $keyword;
        }
    }
    return null;
}

/**
 * Returns the full rule array (severity, alert_type, title_sw, desc_sw_tpl)
 * for a given disease keyword, or the DEFAULT_RULE if not found / null.
 */
function get_disease_rule(?string $diseaseKeyword): array
{
    if ($diseaseKeyword !== null && isset(DISEASE_RULES[$diseaseKeyword])) {
        return DISEASE_RULES[$diseaseKeyword];
    }
    return DEFAULT_RULE;
}

/**
 * Builds the final Swahili description by inserting the location into the template.
 */
function build_swahili_description(array $rule, string $location): string
{
    return sprintf($rule['desc_sw_tpl'], $location);
}
