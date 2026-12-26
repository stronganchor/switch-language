<?php
// Offline integration check. No WordPress database or translation service.
if (PHP_SAPI !== 'cli') { exit; }
$src = file_get_contents(dirname(__DIR__) . '/switch-language.php');
$start = strpos($src, 'function sl_bulk_source_allowed(');
$stop = strpos($src, 'function sl_build_translation_report_message(', $start);
eval(substr($src, $start, $stop - $start));
function get_option($key, $default) {
    if ($key !== 'sl_bulk_source_review_v1') { throw new Exception('wrong option'); }
    return $GLOBALS['review'] ?? $default;
}
function sl_is_text_only_shortcodes($text) { return false; }
function sl_mask_shortcodes($text, &$map) { return $text; }
function sl_deepl_translate_text($text, $target, $source, &$error) {
    $GLOBALS['sent'][] = $text;
    return 'translated';
}
function is_wp_error($value) { return false; }
function sl_restore_shortcodes($text, $map) { return $text; }
function sl_translation_preserves_shortcodes($text, $translation) { return true; }
$wpdb = new class {
    public $prefix = 'stub_';
    public $saved = [];
    function prepare($sql, $id, $lang) { return $id; }
    function get_var($id) { return $id === 4 ? 'manual' : null; }
    function insert($table, $data) { $this->saved[] = $data['extracted_text_id']; return 1; }
};
$rows = [];
foreach ([1 => 'public', 2 => 'unverified', 3 => 'changed', 4 => 'manual', 5 => 'new'] as $id => $text) {
    $rows[] = (object) ['id' => $id, 'original_text' => $text];
}
$review = ['through' => 4, 'verified' => [1 => hash('sha256', 'public'),
    3 => hash('sha256', 'original'), 4 => hash('sha256', 'manual')]];
foreach ([[$review, ['public','new'], 2], [[], [], 5], [false, [], 5],
    [null, ['public','unverified','changed','new'], 0]] as [$review, $expected, $held]) {
    $sent = $wpdb->saved = [];
    $n = sl_translate_and_display_texts('EN', 'DE', $rows, $report);
    if ($sent !== $expected || $n !== count($expected) || $report['held_for_review'] !== $held ||
        $n !== count($wpdb->saved) || in_array(4, $wpdb->saved, true)) {
        throw new Exception('Unexpected send, skip or write');
    }
}
echo "Legacy, changed, manual, malformed, new and unrestricted cases passed.\n";
