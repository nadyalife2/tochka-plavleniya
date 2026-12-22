<?php
/**
 * wp_harness.php — Isolated Mock-WP PHP Harness for ТОЧКА ПЛАВЛЕНИЯ E2E Tests.
 *
 * Modes:
 *   1. Self-test mode:   php wp_harness.php --self-test
 *   2. Worker mode:      php wp_harness.php [--worker] [--request-file=path] (or JSON on STDIN)
 *   3. Library mode:     require_once 'wp_harness.php' (defines Mock-WP globals/functions without auto-dispatch)
 */

declare(strict_types=1);

if (!defined('TCHP_WP_HARNESS_LOADED')) {
    define('TCHP_WP_HARNESS_LOADED', true);
}

$__tchp_repo_root = realpath(dirname(__DIR__, 3)) ?: dirname(__DIR__, 3);
if (!defined('TCHP_HARNESS_REPO_ROOT')) {
    define('TCHP_HARNESS_REPO_ROOT', $__tchp_repo_root);
}

// ---------------------------------------------------------------------------
// UTF-8 mbstring Polyfills (for php_portable CLI without ext/mbstring)
// ---------------------------------------------------------------------------
if (!function_exists('mb_strlen')) {
    function mb_strlen(string $string, ?string $encoding = null): int {
        $count = preg_match_all('/./us', $string, $m);
        return $count === false ? strlen($string) : $count;
    }
}
if (!function_exists('mb_substr')) {
    function mb_substr(string $string, int $start, ?int $length = null, ?string $encoding = null): string {
        $chars = preg_split('//u', $string, -1, PREG_SPLIT_NO_EMPTY);
        if (!is_array($chars)) {
            return $length === null ? substr($string, $start) : substr($string, $start, $length);
        }
        return implode('', array_slice($chars, $start, $length));
    }
}
if (!function_exists('mb_strtolower')) {
    function mb_strtolower(string $string, ?string $encoding = null): string {
        static $cyrMap = [
            'А'=>'а','Б'=>'б','В'=>'в','Г'=>'г','Д'=>'д','Е'=>'е','Ё'=>'ё','Ж'=>'ж','З'=>'з',
            'И'=>'и','Й'=>'й','К'=>'к','Л'=>'л','М'=>'м','Н'=>'н','О'=>'о','П'=>'п','Р'=>'р',
            'С'=>'с','Т'=>'т','У'=>'у','Ф'=>'ф','Х'=>'х','Ц'=>'ц','Ч'=>'ч','Ш'=>'ш','Щ'=>'щ',
            'Ъ'=>'ъ','Ы'=>'ы','Ь'=>'ь','Э'=>'э','Ю'=>'ю','Я'=>'я',
        ];
        return strtolower(strtr($string, $cyrMap));
    }
}

// ---------------------------------------------------------------------------
// Global Mock State
// ---------------------------------------------------------------------------
$GLOBALS['mock_posts'] = [];
$GLOBALS['mock_meta'] = [];
$GLOBALS['mock_options'] = [
    'blogname' => 'ТОЧКА ПЛАВЛЕНИЯ',
    'blogdescription' => 'Инженерный справочник по пайке и монтажу',
    'home' => 'https://tochka-plavleniya.ru',
    'siteurl' => 'https://tochka-plavleniya.ru',
    'rank_math_modules' => [],
];
$GLOBALS['mock_transients'] = [];
$GLOBALS['mock_terms'] = [];
$GLOBALS['mock_post_terms'] = [];
$GLOBALS['mock_current_user_id'] = 42;
$GLOBALS['mock_roles'] = [];
$GLOBALS['mock_users'] = [];
$GLOBALS['mock_hooks'] = [];
$GLOBALS['mock_did_action'] = [];
$GLOBALS['mock_rest_routes'] = [];
$GLOBALS['mock_shortcodes'] = [];
$GLOBALS['shortcode_tags'] = [];
$GLOBALS['mock_meta_registrations'] = [];
$GLOBALS['mock_meta_conflicts'] = [];
$GLOBALS['registered_post_meta'] = [];
$GLOBALS['mock_block_patterns'] = [];
$GLOBALS['mock_block_pattern_categories'] = [];
$GLOBALS['mock_block_styles'] = [];
$GLOBALS['mock_editor_styles'] = [];
$GLOBALS['mock_theme_supports'] = [];
$GLOBALS['mock_nav_menus'] = [];
$GLOBALS['mock_enqueued_styles'] = [];
$GLOBALS['mock_registered_styles'] = [];
$GLOBALS['mock_enqueued_scripts'] = [];
$GLOBALS['mock_registered_scripts'] = [];
$GLOBALS['mock_inline_scripts'] = [];
$GLOBALS['mock_localized_scripts'] = [];
$GLOBALS['mock_meta_boxes'] = [];
$GLOBALS['mock_management_pages'] = [];
$GLOBALS['mock_removed_menus'] = [];
$GLOBALS['mock_removed_post_type_supports'] = [];
$GLOBALS['mock_theme_dir'] = TCHP_HARNESS_REPO_ROOT . DIRECTORY_SEPARATOR . 'wp-content' . DIRECTORY_SEPARATOR . 'themes' . DIRECTORY_SEPARATOR . 'tchp';
$GLOBALS['mock_theme_uri'] = 'https://tochka-plavleniya.ru/wp-content/themes/tchp';
$GLOBALS['mock_home_url'] = 'https://tochka-plavleniya.ru/';
$GLOBALS['mock_status_code'] = null;
$GLOBALS['mock_redirect'] = null;
$GLOBALS['mock_headers'] = [];
$GLOBALS['mock_php_errors'] = [];
$GLOBALS['mock_query_state'] = [
    'is_front_page' => false,
    'is_home' => false,
    'is_single' => false,
    'is_singular' => false,
    'is_page' => false,
    'is_page_template' => false,
    'is_category' => false,
    'is_tag' => false,
    'is_archive' => false,
    'is_search' => false,
    'is_404' => false,
    'is_admin' => false,
    'queried_object' => null,
    'queried_object_id' => 0,
    'query_vars' => [],
    'search_query' => '',
];

function tchp_harness_reset_state(): void {
    global $mock_posts, $mock_meta, $mock_options, $mock_transients, $mock_terms, $mock_post_terms;
    global $mock_current_user_id, $mock_roles, $mock_users, $mock_hooks, $mock_did_action;
    global $mock_rest_routes, $mock_shortcodes, $shortcode_tags;
    global $mock_meta_registrations, $mock_meta_conflicts, $registered_post_meta;
    global $mock_block_patterns, $mock_block_pattern_categories, $mock_block_styles, $mock_editor_styles;
    global $mock_theme_supports, $mock_nav_menus, $mock_enqueued_styles, $mock_registered_styles;
    global $mock_enqueued_scripts, $mock_registered_scripts, $mock_inline_scripts, $mock_localized_scripts;
    global $mock_meta_boxes, $mock_management_pages, $mock_removed_menus, $mock_removed_post_type_supports;
    global $mock_status_code, $mock_redirect, $mock_headers, $mock_php_errors, $mock_query_state;
    global $wp_query, $wp_the_query, $post;

    $mock_posts = [];
    $mock_meta = [];
    $mock_options = [
        'blogname' => 'ТОЧКА ПЛАВЛЕНИЯ',
        'blogdescription' => 'Инженерный справочник по пайке и монтажу',
        'home' => 'https://tochka-plavleniya.ru',
        'siteurl' => 'https://tochka-plavleniya.ru',
        'rank_math_modules' => [],
    ];
    $mock_transients = [];
    $mock_terms = [];
    $mock_post_terms = [];
    $mock_current_user_id = 42;
    $mock_hooks = [];
    $mock_did_action = [];
    $mock_rest_routes = [];
    $mock_shortcodes = [];
    $shortcode_tags = [];
    $mock_meta_registrations = [];
    $mock_meta_conflicts = [];
    $registered_post_meta = [];
    $mock_block_patterns = [];
    $mock_block_pattern_categories = [];
    $mock_block_styles = [];
    $mock_editor_styles = [];
    $mock_theme_supports = [];
    $mock_nav_menus = [];
    $mock_enqueued_styles = [];
    $mock_registered_styles = [];
    $mock_enqueued_scripts = [];
    $mock_registered_scripts = [];
    $mock_inline_scripts = [];
    $mock_localized_scripts = [];
    $mock_meta_boxes = [];
    $mock_management_pages = [];
    $mock_removed_menus = [];
    $mock_removed_post_type_supports = [];
    $mock_status_code = null;
    $mock_redirect = null;
    $mock_headers = [];
    $mock_php_errors = [];
    $mock_query_state = [
        'is_front_page' => false,
        'is_home' => false,
        'is_single' => false,
        'is_singular' => false,
        'is_page' => false,
        'is_page_template' => false,
        'is_category' => false,
        'is_tag' => false,
        'is_archive' => false,
        'is_search' => false,
        'is_404' => false,
        'is_admin' => false,
        'queried_object' => null,
        'queried_object_id' => 0,
        'query_vars' => [],
        'search_query' => '',
    ];

    $mock_roles = [
        'administrator' => new class {
            public array $caps = ['tchp_review_content' => true, 'edit_posts' => true];
            public function has_cap(string $cap): bool { return !empty($this->caps[$cap]); }
            public function add_cap(string $cap): void { $this->caps[$cap] = true; }
        },
        'editor' => new class {
            public array $caps = ['tchp_review_content' => true, 'edit_posts' => true];
            public function has_cap(string $cap): bool { return !empty($this->caps[$cap]); }
            public function add_cap(string $cap): void { $this->caps[$cap] = true; }
        },
    ];

    $u42 = new stdClass();
    $u42->ID = 42;
    $u42->display_name = 'Инженер ОТК Иванов';
    $u42->user_login = 'ivanov';
    $u1 = new stdClass();
    $u1->ID = 1;
    $u1->display_name = 'Главный редактор';
    $u1->user_login = 'admin';
    $mock_users = [42 => $u42, 1 => $u1];

    $wp_query = new WP_Query([]);
    $wp_the_query = $wp_query;
    $post = null;

    // Default WP core filter for the_content shortcodes
    add_filter('the_content', 'do_shortcode', 11, 1);
}

// ---------------------------------------------------------------------------
// Core Classes (WP_Error, WP_REST_Request, WP_REST_Response, WP_Term, WP_Query)
// ---------------------------------------------------------------------------
if (!class_exists('WP_Error')) {
    class WP_Error {
        public $code;
        public $message;
        public $data;
        public function __construct($code = '', $message = '', $data = []) {
            $this->code = $code;
            $this->message = $message;
            $this->data = $data;
        }
        public function get_error_code() { return $this->code; }
        public function get_error_message() { return $this->message; }
        public function get_error_data() { return $this->data; }
    }
}

if (!function_exists('is_wp_error')) {
    function is_wp_error($thing): bool {
        return $thing instanceof WP_Error;
    }
}

if (!class_exists('WP_REST_Request')) {
    class WP_REST_Request implements ArrayAccess {
        public string $method;
        public string $route;
        public array $params = [];
        public function __construct(string $method = 'GET', string $route = '/') {
            $this->method = $method;
            $this->route = $route;
        }
        public function set_param($k, $v): void { $this->params[$k] = $v; }
        public function get_param($k) { return $this->params[$k] ?? null; }
        public function get_params(): array { return $this->params; }
        public function get_json_params(): array { return $this->params; }
        #[\ReturnTypeWillChange]
        public function offsetExists($offset): bool { return isset($this->params[$offset]); }
        #[\ReturnTypeWillChange]
        public function offsetGet($offset) { return $this->params[$offset] ?? null; }
        #[\ReturnTypeWillChange]
        public function offsetSet($offset, $value): void { $this->params[$offset] = $value; }
        #[\ReturnTypeWillChange]
        public function offsetUnset($offset): void { unset($this->params[$offset]); }
    }
}

if (!class_exists('WP_REST_Response')) {
    class WP_REST_Response {
        public $data;
        public int $status;
        public function __construct($data = null, int $status = 200) {
            $this->data = $data;
            $this->status = $status;
        }
    }
}

if (!function_exists('rest_ensure_response')) {
    function rest_ensure_response($response) {
        if ($response instanceof WP_REST_Response || is_wp_error($response)) {
            return $response;
        }
        return new WP_REST_Response($response, 200);
    }
}

if (!class_exists('WP_Term')) {
    class WP_Term {
        public int $term_id = 0;
        public string $name = '';
        public string $slug = '';
        public string $taxonomy = 'category';
        public string $description = '';
        public int $count = 0;
        public function __construct(array $props = []) {
            foreach ($props as $k => $v) {
                $this->$k = $v;
            }
        }
    }
}

if (!class_exists('WP_Query')) {
    class WP_Query {
        public array $posts = [];
        public int $post_count = 0;
        public int $found_posts = 0;
        public int $current_post = -1;
        public int $max_num_pages = 1;
        public ?object $post = null;

        public function __construct(array $args = []) {
            if (isset($args['_posts']) && is_array($args['_posts'])) {
                $this->posts = array_values($args['_posts']);
            } elseif (!empty($args)) {
                $this->posts = array_values(get_posts($args));
            }
            $this->post_count = count($this->posts);
            $this->found_posts = $args['_found_posts'] ?? $this->post_count;
            $this->max_num_pages = max(1, (int)($args['_max_num_pages'] ?? 1));
        }

        public function have_posts(): bool {
            return ($this->current_post + 1) < $this->post_count;
        }

        public function the_post(): ?object {
            $this->current_post++;
            $this->post = $this->posts[$this->current_post] ?? null;
            $GLOBALS['post'] = $this->post;
            return $this->post;
        }

        public function reset_postdata(): void {
            $this->current_post = -1;
            $this->post = $this->posts[0] ?? null;
            $GLOBALS['post'] = $this->post;
        }
    }
}

class TCHP_Harness_Redirect_Exception extends RuntimeException {
    public string $location;
    public int $status;
    public function __construct(string $location, int $status) {
        parent::__construct("Redirect to {$location} ({$status})");
        $this->location = $location;
        $this->status = $status;
    }
}

// ---------------------------------------------------------------------------
// Priority-Sorted Hooks & Filters
// ---------------------------------------------------------------------------
function add_filter(string $tag, $callback, int $priority = 10, int $accepted_args = 1): bool {
    global $mock_hooks;
    $mock_hooks[$tag][$priority][] = [
        'callback' => $callback,
        'accepted_args' => $accepted_args,
    ];
    return true;
}

function add_action(string $tag, $callback, int $priority = 10, int $accepted_args = 1): bool {
    return add_filter($tag, $callback, $priority, $accepted_args);
}

function remove_filter(string $tag, $callback, int $priority = 10): bool {
    global $mock_hooks;
    if (empty($mock_hooks[$tag][$priority])) {
        return false;
    }
    $removed = false;
    foreach ($mock_hooks[$tag][$priority] as $idx => $entry) {
        if ($entry['callback'] === $callback) {
            unset($mock_hooks[$tag][$priority][$idx]);
            $removed = true;
        }
    }
    $mock_hooks[$tag][$priority] = array_values($mock_hooks[$tag][$priority]);
    return $removed;
}

function remove_action(string $tag, $callback, int $priority = 10): bool {
    return remove_filter($tag, $callback, $priority);
}

function has_filter(string $tag, $callback = false) {
    global $mock_hooks;
    if (empty($mock_hooks[$tag])) {
        return false;
    }
    if ($callback === false) {
        foreach ($mock_hooks[$tag] as $items) {
            if (!empty($items)) return true;
        }
        return false;
    }
    foreach ($mock_hooks[$tag] as $prio => $items) {
        foreach ($items as $entry) {
            if ($entry['callback'] === $callback) return $prio;
        }
    }
    return false;
}

function has_action(string $tag, $callback = false) {
    return has_filter($tag, $callback);
}

function apply_filters(string $tag, $value, ...$args) {
    global $mock_hooks;
    if (empty($mock_hooks[$tag])) {
        return $value;
    }
    $priorities = array_keys($mock_hooks[$tag]);
    sort($priorities, SORT_NUMERIC);
    $all_args = array_merge([$value], $args);
    foreach ($priorities as $prio) {
        foreach ($mock_hooks[$tag][$prio] as $entry) {
            $cb = $entry['callback'];
            if (!is_callable($cb)) {
                continue;
            }
            $n = max(1, (int)$entry['accepted_args']);
            $all_args[0] = $value;
            $slice = array_slice($all_args, 0, $n);
            $value = $cb(...$slice);
        }
    }
    return $value;
}

function do_action(string $tag, ...$args): void {
    global $mock_hooks, $mock_did_action;
    $mock_did_action[$tag] = ($mock_did_action[$tag] ?? 0) + 1;
    if (empty($mock_hooks[$tag])) {
        return;
    }
    $priorities = array_keys($mock_hooks[$tag]);
    sort($priorities, SORT_NUMERIC);
    foreach ($priorities as $prio) {
        foreach ($mock_hooks[$tag][$prio] as $entry) {
            $cb = $entry['callback'];
            if (!is_callable($cb)) {
                continue;
            }
            $n = max(0, (int)$entry['accepted_args']);
            $slice = $n > 0 ? array_slice($args, 0, $n) : [];
            $cb(...$slice);
        }
    }
}

function did_action(string $tag): int {
    global $mock_did_action;
    return (int)($mock_did_action[$tag] ?? 0);
}

function __return_false(): bool { return false; }
function __return_true(): bool { return true; }
function __return_empty_array(): array { return []; }
function __return_zero(): int { return 0; }
function __return_null() { return null; }

// ---------------------------------------------------------------------------
// Auth, Users, Roles, Options, Transients
// ---------------------------------------------------------------------------
function get_role(string $slug) {
    global $mock_roles;
    return $mock_roles[$slug] ?? null;
}

function get_current_user_id(): int {
    global $mock_current_user_id;
    return (int)$mock_current_user_id;
}

function is_user_logged_in(): bool {
    return get_current_user_id() > 0;
}

function user_can($user_id, string $cap, ...$args): bool {
    $uid = (int)$user_id;
    if ($uid <= 0) return false;
    if ($cap === 'tchp_review_content') return $uid === 42 || $uid === 1;
    if ($cap === 'edit_post' || $cap === 'edit_posts') return $uid === 42 || $uid === 1;
    return false;
}

function current_user_can(string $cap, ...$args): bool {
    return user_can(get_current_user_id(), $cap, ...$args);
}

function get_userdata($user_id) {
    global $mock_users;
    return $mock_users[(int)$user_id] ?? null;
}

function get_option(string $key, $default = false) {
    global $mock_options;
    return array_key_exists($key, $mock_options) ? $mock_options[$key] : $default;
}

function update_option(string $key, $value): bool {
    global $mock_options;
    $mock_options[$key] = $value;
    return true;
}

function delete_option(string $key): bool {
    global $mock_options;
    unset($mock_options[$key]);
    return true;
}

function get_transient(string $key) {
    global $mock_transients;
    return $mock_transients[$key] ?? false;
}

function set_transient(string $key, $value, int $expiration = 0): bool {
    global $mock_transients;
    $mock_transients[$key] = $value;
    return true;
}

function delete_transient(string $key): bool {
    global $mock_transients;
    unset($mock_transients[$key]);
    return true;
}

function current_time(string $type = 'mysql') {
    if ($type === 'timestamp' || $type === 'U') return time();
    if ($type === 'c') return gmdate('c');
    return gmdate('Y-m-d H:i:s');
}

// ---------------------------------------------------------------------------
// Sanitization, Escaping, i18n, Formatting
// ---------------------------------------------------------------------------
function sanitize_key($key): string {
    return strtolower((string)preg_replace('/[^a-zA-Z0-9_\-]/', '', (string)$key));
}

function sanitize_text_field($str): string {
    return trim(strip_tags((string)$str));
}

function wp_strip_all_tags($string, bool $remove_breaks = false): string {
    $string = preg_replace('@<(script|style)[^>]*?>.*?</\\1>@si', '', (string)$string);
    $string = strip_tags((string)$string);
    if ($remove_breaks) {
        $string = preg_replace('/[\r\n\t ]+/', ' ', $string);
    }
    return trim((string)$string);
}

function absint($val): int {
    return abs((int)$val);
}

function esc_html($str): string {
    return htmlspecialchars((string)$str, ENT_QUOTES, 'UTF-8');
}

function esc_attr($str): string {
    return htmlspecialchars((string)$str, ENT_QUOTES, 'UTF-8');
}

function esc_textarea($str): string {
    return htmlspecialchars((string)$str, ENT_QUOTES, 'UTF-8');
}

function esc_url($url): string {
    $url = trim((string)$url);
    if ($url === '') return '';
    if (preg_match('/^\s*(javascript|vbscript|data\s*:\s*text\/html):/i', $url)) {
        return '';
    }
    return htmlspecialchars($url, ENT_QUOTES, 'UTF-8');
}

function esc_url_raw($url): string {
    $url = trim((string)$url);
    if (preg_match('/^\s*(javascript|vbscript|data\s*:\s*text\/html):/i', $url)) {
        return '';
    }
    return filter_var($url, FILTER_SANITIZE_URL) ?: '';
}

function wp_kses_post($data): string {
    $html = (string)$data;
    // Strip dangerous executable tags completely
    $html = preg_replace('#<(script|iframe|object|embed|applet|style|svg\s+onload)[^>]*>.*?</\1>#is', '', $html);
    $html = preg_replace('#<(script|iframe|object|embed|applet)[^>]*?/?>#is', '', $html);
    // Strip inline event handlers (on*=...)
    $html = preg_replace('/\s+on[a-z]+\s*=\s*(?:"[^"]*"|\'[^\']*\'|[^\s>]+)/i', '', $html);
    // Neutralize javascript:/vbscript:/data:text/html in href/src/action
    $html = preg_replace('/\b(href|src|action|xlink:href)\s*=\s*(["\'])\s*(?:javascript|vbscript|data\s*:\s*text\/html)\s*:[^"\']*\2/i', '$1=$2#$2', $html);
    $html = preg_replace('/\b(href|src|action)\s*=\s*(?:javascript|vbscript):[^\s>]*/i', '$1="#"', $html);
    return $html;
}

function wp_kses($string, $allowed_html = [], $allowed_protocols = []): string {
    return wp_kses_post($string);
}

function wp_json_encode($data, int $options = 0, int $depth = 512) {
    return json_encode($data, $options | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES, $depth);
}

function wp_unslash($value) {
    if (is_array($value)) {
        return array_map('wp_unslash', $value);
    }
    return is_string($value) ? stripslashes($value) : $value;
}

function wp_parse_args($args, array $defaults = []): array {
    if (is_object($args)) {
        $parsed = get_object_vars($args);
    } elseif (is_array($args)) {
        $parsed = $args;
    } else {
        parse_str((string)$args, $parsed);
    }
    return array_merge($defaults, $parsed);
}

function wp_trim_words(string $text, int $num_words = 55, ?string $more = null): string {
    $more = $more ?? '…';
    $text = wp_strip_all_tags($text);
    $words = preg_split('/\s+/u', $text, -1, PREG_SPLIT_NO_EMPTY);
    if (!$words || count($words) <= $num_words) {
        return $text;
    }
    return implode(' ', array_slice($words, 0, $num_words)) . $more;
}

function sanitize_title($str): string {
    $translit = [
        'а'=>'a','б'=>'b','в'=>'v','г'=>'g','д'=>'d','е'=>'e','ё'=>'e','ж'=>'zh','з'=>'z',
        'и'=>'i','й'=>'y','к'=>'k','л'=>'l','м'=>'m','н'=>'n','о'=>'o','п'=>'p','р'=>'r',
        'с'=>'s','т'=>'t','у'=>'u','ф'=>'f','х'=>'kh','ц'=>'ts','ч'=>'ch','ш'=>'sh','щ'=>'shch',
        'ъ'=>'','ы'=>'y','ь'=>'','э'=>'e','ю'=>'yu','я'=>'ya',
        'А'=>'a','Б'=>'b','В'=>'v','Г'=>'g','Д'=>'d','Е'=>'e','Ё'=>'e','Ж'=>'zh','З'=>'z',
        'И'=>'i','Й'=>'y','К'=>'k','Л'=>'l','М'=>'m','Н'=>'n','О'=>'o','П'=>'p','Р'=>'r',
        'С'=>'s','Т'=>'t','У'=>'u','Ф'=>'f','Х'=>'kh','Ц'=>'ts','Ч'=>'ch','Ш'=>'sh','Щ'=>'shch',
        'Ъ'=>'','Ы'=>'y','Ь'=>'','Э'=>'e','Ю'=>'yu','Я'=>'ya',' '=>'-'
    ];
    $str = strtr((string)$str, $translit);
    $str = strtolower($str);
    $str = (string)preg_replace('/[^a-z0-9_\-]/', '', $str);
    $str = (string)preg_replace('/-+/', '-', trim($str, '-'));
    return $str ?: 'section';
}

function selected($selected, $current = true, bool $echo = true): string {
    $res = ((string)$selected === (string)$current) ? ' selected="selected"' : '';
    if ($echo) echo $res;
    return $res;
}

function checked($checked, $current = true, bool $echo = true): string {
    $res = ((string)$checked === (string)$current) ? ' checked="checked"' : '';
    if ($echo) echo $res;
    return $res;
}

function date_i18n(string $format, ?int $timestamp = null): string {
    return date($format, $timestamp ?? time());
}

function __(string $text, string $domain = 'default'): string { return $text; }
function _e(string $text, string $domain = 'default'): void { echo $text; }
function esc_html__(string $text, string $domain = 'default'): string { return esc_html($text); }
function esc_attr__(string $text, string $domain = 'default'): string { return esc_attr($text); }
function trailingslashit(string $s): string { return rtrim($s, '/\\') . '/'; }
function untrailingslashit(string $s): string { return rtrim($s, '/\\'); }

// ---------------------------------------------------------------------------
// Shortcode Engine (add_shortcode, do_shortcode, shortcode_atts, etc.)
// ---------------------------------------------------------------------------
function add_shortcode(string $tag, callable $callback): void {
    global $shortcode_tags, $mock_shortcodes;
    $shortcode_tags[$tag] = $callback;
    $mock_shortcodes[$tag] = $callback;
}

function remove_shortcode(string $tag): void {
    global $shortcode_tags, $mock_shortcodes;
    unset($shortcode_tags[$tag], $mock_shortcodes[$tag]);
}

function shortcode_exists(string $tag): bool {
    global $shortcode_tags;
    return isset($shortcode_tags[$tag]);
}

function shortcode_atts(array $pairs, $atts, string $shortcode = ''): array {
    $atts = (array)$atts;
    $out = [];
    foreach ($pairs as $name => $default) {
        if (array_key_exists($name, $atts)) {
            $out[$name] = $atts[$name];
        } else {
            $out[$name] = $default;
        }
    }
    return $out;
}

function shortcode_parse_atts(string $text): array {
    $atts = [];
    $text = preg_replace("/[\x{00a0}\x{200b}]+/u", ' ', $text);
    $pattern = '/([\w-]+)\s*=\s*"([^"]*)"(?:\s|$)|([\w-]+)\s*=\s*\'([^\']*)\'(?:\s|$)|([\w-]+)\s*=\s*([^\s\'"]+)(?:\s|$)|"([^"]*)"(?:\s|$)|\'([^\']*)\'(?:\s|$)|(\S+)(?:\s|$)/';
    if (preg_match_all($pattern, trim((string)$text), $matches, PREG_SET_ORDER)) {
        foreach ($matches as $m) {
            if (!empty($m[1])) {
                $atts[strtolower($m[1])] = stripcslashes($m[2]);
            } elseif (!empty($m[3])) {
                $atts[strtolower($m[3])] = stripcslashes($m[4]);
            } elseif (!empty($m[5])) {
                $atts[strtolower($m[5])] = stripcslashes($m[6]);
            } elseif (isset($m[7]) && $m[7] !== '') {
                $atts[] = stripcslashes($m[7]);
            } elseif (isset($m[8]) && $m[8] !== '') {
                $atts[] = stripcslashes($m[8]);
            } elseif (isset($m[9])) {
                $atts[] = stripcslashes($m[9]);
            }
        }
    }
    return $atts;
}

function do_shortcode(string $content): string {
    global $shortcode_tags;
    if (false === strpos($content, '[') || empty($shortcode_tags)) {
        return $content;
    }
    $tagnames = array_keys($shortcode_tags);
    $tagregexp = implode('|', array_map(static fn($t) => preg_quote((string)$t, '/'), $tagnames));

    // Single-pass WP-compatible regex (enclosing shortcodes call do_shortcode() on $content,
    // and [[escaped]] unescapes once without re-evaluating on a second pass).
    $pattern = '/\[(\[?)(' . $tagregexp . ')(?![\w-])([^\]\/]*(?:\/(?!\])[^\]\/]*)*?)(?:(\/)\]|\](?:([^\[]*(?:\[(?!\/\2\])[^\[]*)*)\[\/\2\])?)(\]?)/s';

    return (string)preg_replace_callback($pattern, static function ($m) use ($shortcode_tags) {
        if ($m[1] === '[' && $m[6] === ']') {
            return substr($m[0], 1, -1);
        }
        $tag = $m[2];
        $attr_str = $m[3] ?? '';
        $inner = $m[5] ?? null;
        $atts = trim($attr_str) !== '' ? shortcode_parse_atts($attr_str) : [];
        $cb = $shortcode_tags[$tag];
        return (string)$cb($atts, $inner, $tag);
    }, $content);
}

function strip_shortcodes(string $content): string {
    global $shortcode_tags;
    if (empty($shortcode_tags) || false === strpos($content, '[')) {
        return $content;
    }
    $tagregexp = implode('|', array_map(static fn($t) => preg_quote((string)$t, '/'), array_keys($shortcode_tags)));
    $pattern = '/\[(\[?)(' . $tagregexp . ')(?![\w-])[^\]]*\](?:.*?\[\/\2\])?(\]?)/s';
    return (string)preg_replace($pattern, '', $content);
}

// ---------------------------------------------------------------------------
// Posts, Meta, Categories, Tags, Loop & Query
// ---------------------------------------------------------------------------
function get_post($post_id = null) {
    global $mock_posts, $post;
    if ($post_id === null) return $post;
    if (is_object($post_id)) return $post_id;
    return $mock_posts[(int)$post_id] ?? null;
}

function get_the_ID(): int {
    global $post;
    return $post ? (int)$post->ID : 0;
}

function the_ID(): void { echo get_the_ID(); }

function get_the_title($post_id = 0): string {
    $p = get_post($post_id ?: null);
    return $p ? (string)($p->post_title ?? '') : '';
}

function the_title(string $before = '', string $after = '', bool $echo = true): string {
    $t = $before . get_the_title() . $after;
    if ($echo) echo $t;
    return $t;
}

function get_post_field(string $field, $post_id = 0) {
    $p = get_post($post_id ?: null);
    return $p ? ($p->$field ?? '') : '';
}

function get_the_content($more_link_text = null, bool $strip_teaser = false, $post_id = 0): string {
    $p = get_post($post_id ?: null);
    return $p ? (string)($p->post_content ?? '') : '';
}

function the_content($more_link_text = null, bool $strip_teaser = false): void {
    echo apply_filters('the_content', get_the_content($more_link_text, $strip_teaser));
}

function has_excerpt($post_id = 0): bool {
    $p = get_post($post_id ?: null);
    return $p && trim((string)($p->post_excerpt ?? '')) !== '';
}

function get_the_excerpt($post_id = 0): string {
    $p = get_post($post_id ?: null);
    if (!$p) return '';
    if (!empty($p->post_excerpt)) return (string)$p->post_excerpt;
    return wp_trim_words((string)($p->post_content ?? ''), 30, '…');
}

function the_excerpt(): void { echo esc_html(get_the_excerpt()); }

function get_permalink($post_id = 0): string {
    $p = get_post($post_id ?: null);
    if (!$p) return home_url('/');
    $slug = $p->post_name ?: ('post-' . $p->ID);
    return home_url('/' . ltrim((string)$slug, '/') . '/');
}

function the_permalink($post_id = 0): void { echo esc_url(get_permalink($post_id)); }

function get_the_author(): string {
    global $post;
    if (!$post) return 'Инженер ОТК';
    $uid = (int)($post->post_author ?? 42);
    return get_the_author_meta('display_name', $uid) ?: 'Инженер ОТК';
}

function the_author(): void { echo esc_html(get_the_author()); }

function get_the_author_meta(string $field = '', $user_id = false): string {
    $uid = $user_id ? (int)$user_id : (int)get_post_field('post_author');
    $u = get_userdata($uid ?: 42);
    if (!$u) return '';
    return (string)($u->$field ?? '');
}

function get_the_date(string $format = 'Y-m-d', $post_id = 0): string {
    $p = get_post($post_id ?: null);
    $raw = $p && !empty($p->post_date) ? (string)$p->post_date : '2026-08-10 12:00:00';
    $ts = strtotime($raw) ?: time();
    return $format === 'c' ? gmdate('c', $ts) : date($format, $ts);
}

function get_the_modified_date(string $format = 'Y-m-d', $post_id = 0): string {
    $p = get_post($post_id ?: null);
    $raw = $p && !empty($p->post_modified) ? (string)$p->post_modified : ($p->post_date ?? '2026-08-10 12:00:00');
    $ts = strtotime((string)$raw) ?: time();
    return $format === 'c' ? gmdate('c', $ts) : date($format, $ts);
}

function get_post_type($post_id = 0): string {
    $p = get_post($post_id ?: null);
    return $p ? (string)($p->post_type ?? 'post') : 'post';
}

function has_post_thumbnail($post_id = 0): bool {
    $p = get_post($post_id ?: null);
    return $p && !empty($p->thumbnail_url);
}

function get_the_post_thumbnail_url($post_id = 0, $size = 'large'): string {
    $p = get_post($post_id ?: null);
    return $p && !empty($p->thumbnail_url) ? (string)$p->thumbnail_url : '';
}

function the_post_thumbnail($size = 'large', array $attr = []): void {
    $url = get_the_post_thumbnail_url(0, $size);
    if (!$url) return;
    $cls = esc_attr($attr['class'] ?? '');
    echo '<img src="' . esc_url($url) . '" class="' . $cls . '" alt="' . esc_attr(get_the_title()) . '" />';
}

function get_the_category($post_id = 0): array {
    global $mock_post_terms, $mock_terms;
    $pid = $post_id ? (int)$post_id : get_the_ID();
    $cats = [];
    foreach (($mock_post_terms[$pid]['category'] ?? []) as $tid) {
        if (isset($mock_terms[$tid])) $cats[] = $mock_terms[$tid];
    }
    return $cats;
}

function get_the_tags($post_id = 0): array {
    global $mock_post_terms, $mock_terms;
    $pid = $post_id ? (int)$post_id : get_the_ID();
    $tags = [];
    foreach (($mock_post_terms[$pid]['post_tag'] ?? []) as $tid) {
        if (isset($mock_terms[$tid])) $tags[] = $mock_terms[$tid];
    }
    return $tags;
}

function get_category_by_slug(string $slug) {
    global $mock_terms;
    $decoded = urldecode($slug);
    foreach ($mock_terms as $term) {
        if (($term->taxonomy ?? 'category') === 'category' && ($term->slug === $slug || urldecode($term->slug) === $decoded)) {
            return $term;
        }
    }
    return false;
}

function get_term_by(string $field, $value, string $taxonomy = 'category') {
    global $mock_terms;
    foreach ($mock_terms as $term) {
        if (($term->taxonomy ?? '') === $taxonomy && (($term->$field ?? null) == $value)) {
            return $term;
        }
    }
    return false;
}

function get_category_link($term_id): string {
    global $mock_terms;
    $t = is_object($term_id) ? $term_id : ($mock_terms[(int)$term_id] ?? null);
    if (!$t) return home_url('/category/all/');
    return home_url('/category/' . rawurlencode($t->slug) . '/');
}

function get_tag_link($term_id): string {
    global $mock_terms;
    $t = is_object($term_id) ? $term_id : ($mock_terms[(int)$term_id] ?? null);
    if (!$t) return home_url('/tag/all/');
    return home_url('/tag/' . rawurlencode($t->slug) . '/');
}

function get_posts(array $args = []): array {
    global $mock_posts;
    $status = $args['post_status'] ?? 'publish';
    $ptype = $args['post_type'] ?? 'post';
    $limit = (int)($args['numberposts'] ?? ($args['posts_per_page'] ?? 10));
    $out = [];
    foreach ($mock_posts as $p) {
        if ($status !== 'any' && ($p->post_status ?? 'publish') !== $status) continue;
        if ($ptype !== 'any' && ($p->post_type ?? 'post') !== $ptype) continue;
        $out[] = $p;
        if ($limit > 0 && count($out) >= $limit) break;
    }
    return $out;
}

function get_previous_post(): ?object { return null; }
function get_next_post(): ?object { return null; }

function get_page_by_path(string $page_path, $output = OBJECT, string $post_type = 'page') {
    global $mock_posts;
    $slug = trim($page_path, '/');
    foreach ($mock_posts as $p) {
        if (($p->post_type ?? 'post') === $post_type && ($p->post_name ?? '') === $slug) {
            return $p;
        }
    }
    return null;
}

function wp_insert_post(array $postarr, bool $wp_error = false) {
    global $mock_posts;
    $id = !empty($postarr['ID']) ? (int)$postarr['ID'] : (empty($mock_posts) ? 1000 : (max(array_keys($mock_posts)) + 1));
    $obj = (object)[
        'ID' => $id,
        'post_title' => $postarr['post_title'] ?? '',
        'post_content' => $postarr['post_content'] ?? '',
        'post_excerpt' => $postarr['post_excerpt'] ?? '',
        'post_name' => $postarr['post_name'] ?? sanitize_title($postarr['post_title'] ?? "post-{$id}"),
        'post_status' => $postarr['post_status'] ?? 'publish',
        'post_type' => $postarr['post_type'] ?? 'post',
        'post_author' => (int)($postarr['post_author'] ?? get_current_user_id()),
        'post_date' => $postarr['post_date'] ?? '2026-08-10 12:00:00',
    ];
    $mock_posts[$id] = $obj;
    do_action('wp_after_insert_post', $id, $obj, !empty($postarr['ID']));
    return $id;
}

function wp_insert_term(string $term, string $taxonomy, array $args = []) {
    global $mock_terms;
    $id = empty($mock_terms) ? 10 : (max(array_keys($mock_terms)) + 1);
    $slug = $args['slug'] ?? sanitize_title($term);
    $t = new WP_Term([
        'term_id' => $id,
        'name' => $term,
        'slug' => $slug,
        'taxonomy' => $taxonomy,
        'description' => $args['description'] ?? '',
    ]);
    $mock_terms[$id] = $t;
    return ['term_id' => $id, 'term_taxonomy_id' => $id];
}

// Loop wrappers
function have_posts(): bool {
    global $wp_query;
    return $wp_query ? $wp_query->have_posts() : false;
}
function the_post(): void {
    global $wp_query;
    if ($wp_query) $wp_query->the_post();
}
function wp_reset_postdata(): void {
    global $wp_query;
    if ($wp_query) $wp_query->reset_postdata();
}

// Query conditionals & state
function get_queried_object() {
    global $mock_query_state, $post;
    return $mock_query_state['queried_object'] ?? $post;
}
function get_queried_object_id(): int {
    global $mock_query_state, $post;
    if (!empty($mock_query_state['queried_object_id'])) {
        return (int)$mock_query_state['queried_object_id'];
    }
    return $post ? (int)$post->ID : 0;
}
function get_query_var(string $var, $default = '') {
    global $mock_query_state;
    return $mock_query_state['query_vars'][$var] ?? $default;
}
function get_search_query(bool $escaped = true): string {
    global $mock_query_state;
    $q = (string)($mock_query_state['search_query'] ?? ($_GET['s'] ?? ''));
    return $escaped ? esc_attr($q) : $q;
}
function is_front_page(): bool { global $mock_query_state; return (bool)$mock_query_state['is_front_page']; }
function is_home(): bool { global $mock_query_state; return (bool)$mock_query_state['is_home']; }
function is_single($post = ''): bool { global $mock_query_state; return (bool)$mock_query_state['is_single']; }
function is_singular($post_types = ''): bool { global $mock_query_state; return (bool)$mock_query_state['is_singular']; }
function is_page($page = ''): bool { global $mock_query_state; return (bool)$mock_query_state['is_page']; }
function is_page_template($template = ''): bool { global $mock_query_state; return (bool)$mock_query_state['is_page_template']; }
function is_category($cat = ''): bool { global $mock_query_state; return (bool)$mock_query_state['is_category']; }
function is_tag($tag = ''): bool { global $mock_query_state; return (bool)$mock_query_state['is_tag']; }
function is_archive(): bool { global $mock_query_state; return (bool)$mock_query_state['is_archive']; }
function is_search(): bool { global $mock_query_state; return (bool)$mock_query_state['is_search']; }
function is_404(): bool { global $mock_query_state; return (bool)$mock_query_state['is_404']; }
function is_admin(): bool { global $mock_query_state; return (bool)$mock_query_state['is_admin']; }
function is_admin_bar_showing(): bool { return false; }

function paginate_links(array $args = []): string { return ''; }
function the_posts_pagination(array $args = []): void {}
function get_the_archive_title(): string {
    $obj = get_queried_object();
    return $obj && !empty($obj->name) ? (string)$obj->name : 'Архив';
}
function the_archive_title(): void { echo esc_html(get_the_archive_title()); }
function get_the_archive_description(): string {
    $obj = get_queried_object();
    return $obj && !empty($obj->description) ? (string)$obj->description : '';
}
function the_archive_description(): void { echo esc_html(get_the_archive_description()); }

// Post Meta + Collision Tracking
function register_post_meta(string $post_type, string $meta_key, array $args): bool {
    global $registered_post_meta, $mock_meta_registrations, $mock_meta_conflicts;
    $entry = [
        'post_type' => $post_type,
        'meta_key' => $meta_key,
        'type' => $args['type'] ?? null,
        'single' => $args['single'] ?? null,
        'show_in_rest' => $args['show_in_rest'] ?? null,
    ];
    if (!empty($mock_meta_registrations[$post_type][$meta_key])) {
        $prev = $mock_meta_registrations[$post_type][$meta_key][0];
        $mock_meta_conflicts[] = [
            'post_type' => $post_type,
            'meta_key' => $meta_key,
            'first' => $prev,
            'duplicate' => $entry,
        ];
    }
    $mock_meta_registrations[$post_type][$meta_key][] = $entry;
    $registered_post_meta[$post_type][$meta_key] = $args;
    return true;
}

function get_post_meta(int $post_id, string $key = '', bool $single = false) {
    global $mock_meta;
    if ($key === '') {
        return $mock_meta[$post_id] ?? [];
    }
    if (!isset($mock_meta[$post_id]) || !array_key_exists($key, $mock_meta[$post_id])) {
        return $single ? '' : [];
    }
    return $single ? $mock_meta[$post_id][$key] : [$mock_meta[$post_id][$key]];
}

function update_post_meta(int $post_id, string $key, $value): bool {
    global $mock_meta;
    $mock_meta[$post_id][$key] = $value;
    return true;
}

function delete_post_meta(int $post_id, string $key): bool {
    global $mock_meta;
    unset($mock_meta[$post_id][$key]);
    return true;
}

function metadata_exists(string $type, int $post_id, string $key): bool {
    global $mock_meta;
    return isset($mock_meta[$post_id]) && array_key_exists($key, $mock_meta[$post_id]);
}

function wp_is_post_revision(int $post_id): bool { return false; }
function wp_is_post_autosave(int $post_id): bool { return false; }

// ---------------------------------------------------------------------------
// Theme, Assets, Gutenberg & Routing APIs
// ---------------------------------------------------------------------------
function add_theme_support(string $feature, ...$args): void {
    global $mock_theme_supports;
    $mock_theme_supports[$feature] = $args ?: true;
}
function current_theme_supports(string $feature): bool {
    global $mock_theme_supports;
    return !empty($mock_theme_supports[$feature]);
}
function set_post_thumbnail_size(int $w = 0, int $h = 0, bool $crop = false): void {}
function add_editor_style($stylesheet = 'editor-style.css'): void {
    global $mock_editor_styles;
    foreach ((array)$stylesheet as $s) {
        $mock_editor_styles[] = (string)$s;
    }
}
function register_nav_menus(array $locations = []): void {
    global $mock_nav_menus;
    foreach ($locations as $loc => $desc) {
        $mock_nav_menus[$loc] = $desc;
    }
}
function has_nav_menu(string $location): bool { return false; }
function wp_nav_menu(array $args = []): string { return ''; }

function get_template_directory(): string {
    global $mock_theme_dir;
    return $mock_theme_dir;
}
function get_stylesheet_directory(): string {
    return get_template_directory();
}
function get_template_directory_uri(): string {
    global $mock_theme_uri;
    return $mock_theme_uri;
}
function get_stylesheet_directory_uri(): string {
    return get_template_directory_uri();
}
function get_stylesheet_uri(): string {
    return get_template_directory_uri() . '/style.css';
}
function wp_get_theme() {
    $style_path = get_template_directory() . '/style.css';
    $version = '4.0.0';
    if (file_exists($style_path)) {
        $raw = (string)file_get_contents($style_path);
        if (preg_match('/^\s*Version:\s*(.+)$/mi', $raw, $m)) {
            $version = trim($m[1]);
        }
    }
    return new class($version) {
        private string $ver;
        public function __construct(string $v) { $this->ver = $v; }
        public function get(string $header): string {
            return $header === 'Version' ? $this->ver : '';
        }
    };
}

function wp_register_style(string $handle, string $src, array $deps = [], $ver = false, string $media = 'all'): void {
    global $mock_registered_styles;
    $mock_registered_styles[$handle] = ['src' => $src, 'deps' => $deps, 'ver' => $ver, 'media' => $media];
}
function wp_enqueue_style(string $handle, string $src = '', array $deps = [], $ver = false, string $media = 'all'): void {
    global $mock_enqueued_styles, $mock_registered_styles;
    if ($src === '' && isset($mock_registered_styles[$handle])) {
        $mock_enqueued_styles[$handle] = $mock_registered_styles[$handle];
    } else {
        $mock_enqueued_styles[$handle] = ['src' => $src, 'deps' => $deps, 'ver' => $ver, 'media' => $media];
    }
}
function wp_register_script(string $handle, string $src, array $deps = [], $ver = false, bool $in_footer = false): void {
    global $mock_registered_scripts;
    $mock_registered_scripts[$handle] = ['src' => $src, 'deps' => $deps, 'ver' => $ver, 'in_footer' => $in_footer];
}
function wp_enqueue_script(string $handle, string $src = '', array $deps = [], $ver = false, bool $in_footer = false): void {
    global $mock_enqueued_scripts, $mock_registered_scripts;
    if ($src === '' && isset($mock_registered_scripts[$handle])) {
        $mock_enqueued_scripts[$handle] = $mock_registered_scripts[$handle];
    } else {
        $mock_enqueued_scripts[$handle] = ['src' => $src, 'deps' => $deps, 'ver' => $ver, 'in_footer' => $in_footer];
    }
}
function wp_add_inline_script(string $handle, string $data, string $position = 'after'): bool {
    global $mock_inline_scripts;
    $mock_inline_scripts[$handle][] = ['data' => $data, 'position' => $position];
    return true;
}
function wp_localize_script(string $handle, string $object_name, array $l10n): bool {
    global $mock_localized_scripts;
    $mock_localized_scripts[$handle][$object_name] = $l10n;
    return true;
}

function register_block_style(string $block_name, array $style_properties): bool {
    global $mock_block_styles;
    $name = $style_properties['name'] ?? 'default';
    $mock_block_styles["{$block_name}:{$name}"] = $style_properties;
    return true;
}
function register_block_pattern_category(string $category_name, array $category_properties): bool {
    global $mock_block_pattern_categories;
    $mock_block_pattern_categories[$category_name] = $category_properties;
    return true;
}
function register_block_pattern(string $pattern_name, array $pattern_properties): bool {
    global $mock_block_patterns;
    $mock_block_patterns[$pattern_name] = $pattern_properties;
    return true;
}

function home_url(string $path = ''): string {
    global $mock_home_url;
    $base = rtrim($mock_home_url, '/');
    if ($path === '' || $path === '/') return $base . '/';
    return $base . '/' . ltrim($path, '/');
}
function site_url(string $path = ''): string { return home_url($path); }
function admin_url(string $path = ''): string { return home_url('/wp-admin/' . ltrim($path, '/')); }
function get_bloginfo(string $show = ''): string {
    global $mock_options;
    return match ($show) {
        'charset' => 'UTF-8',
        'name' => (string)($mock_options['blogname'] ?? 'ТОЧКА ПЛАВЛЕНИЯ'),
        'description' => (string)($mock_options['blogdescription'] ?? ''),
        'url', 'wpurl' => home_url('/'),
        default => '',
    };
}
function bloginfo(string $show = ''): void { echo esc_html(get_bloginfo($show)); }
function language_attributes(string $doctype = 'html'): void { echo 'lang="ru-RU"'; }
function body_class($class = ''): void {
    $classes = ['font-sans'];
    if ($class) $classes = array_merge($classes, (array)$class);
    echo 'class="' . esc_attr(implode(' ', $classes)) . '"';
}
function post_class($class = '', $post_id = null): void {
    $classes = ['post', 'type-post'];
    if ($class) $classes = array_merge($classes, (array)$class);
    echo 'class="' . esc_attr(implode(' ', $classes)) . '"';
}
function wp_body_open(): void { do_action('wp_body_open'); }

function wp_head(): void {
    global $mock_enqueued_styles, $mock_enqueued_scripts;
    if (current_theme_supports('title-tag')) {
        $t = is_singular() ? (get_the_title() . ' — ТОЧКА ПЛАВЛЕНИЯ') : get_bloginfo('name');
        echo '<title>' . esc_html($t) . "</title>\n";
    }
    foreach ($mock_enqueued_styles as $handle => $info) {
        if (!empty($info['src'])) {
            echo '<link rel="stylesheet" id="' . esc_attr($handle) . '-css" href="' . esc_url($info['src']) . "\" />\n";
        }
    }
    foreach ($mock_enqueued_scripts as $handle => $info) {
        if (!empty($info['src']) && empty($info['in_footer'])) {
            echo '<script id="' . esc_attr($handle) . '-js" src="' . esc_url($info['src']) . "\"></script>\n";
        }
    }
    do_action('wp_head');
}

function wp_footer(): void {
    global $mock_enqueued_scripts;
    foreach ($mock_enqueued_scripts as $handle => $info) {
        if (!empty($info['src']) && !empty($info['in_footer'])) {
            echo '<script id="' . esc_attr($handle) . '-js" src="' . esc_url($info['src']) . "\"></script>\n";
        }
    }
    do_action('wp_footer');
}

function get_header(?string $name = null): void {
    do_action('get_header', $name);
    $dir = get_template_directory();
    $candidates = [];
    if ($name) {
        $candidates[] = $dir . "/header-{$name}.php";
        $candidates[] = $dir . "/includes/header-{$name}.php";
    }
    $candidates[] = $dir . '/header.php';
    $candidates[] = $dir . '/includes/header.php';
    foreach ($candidates as $file) {
        if (file_exists($file)) {
            include $file;
            return;
        }
    }
}

function get_footer(?string $name = null): void {
    do_action('get_footer', $name);
    $dir = get_template_directory();
    $candidates = [];
    if ($name) {
        $candidates[] = $dir . "/footer-{$name}.php";
        $candidates[] = $dir . "/includes/footer-{$name}.php";
    }
    $candidates[] = $dir . '/footer.php';
    $candidates[] = $dir . '/includes/footer.php';
    foreach ($candidates as $file) {
        if (file_exists($file)) {
            include $file;
            return;
        }
    }
}

function get_template_part(string $slug, ?string $name = null): void {
    $dir = get_template_directory();
    if ($name && file_exists($dir . "/{$slug}-{$name}.php")) {
        include $dir . "/{$slug}-{$name}.php";
        return;
    }
    if (file_exists($dir . "/{$slug}.php")) {
        include $dir . "/{$slug}.php";
    }
}

function status_header(int $code, string $description = ''): void {
    global $mock_status_code;
    $mock_status_code = $code;
    @http_response_code($code);
}

function wp_safe_redirect(string $location, int $status = 302, string $x_redirect_by = 'WordPress'): bool {
    global $mock_redirect, $mock_status_code, $mock_headers;
    $mock_redirect = ['url' => $location, 'status' => $status];
    $mock_status_code = $status;
    $mock_headers[] = 'Location: ' . $location;
    @http_response_code($status);
    return true;
}

function wp_redirect(string $location, int $status = 302): bool {
    return wp_safe_redirect($location, $status);
}

function comments_open($post_id = null): bool {
    return (bool)apply_filters('comments_open', true, $post_id);
}
function pings_open($post_id = null): bool {
    return (bool)apply_filters('pings_open', true, $post_id);
}
function get_comments_number($post_id = 0): int { return 0; }
function comments_template(): void {}

// Admin / REST / Misc stubs
function register_rest_route(string $namespace, string $route, array $args = []): void {
    global $mock_rest_routes;
    $mock_rest_routes[$namespace . $route] = $args;
}
function add_meta_box($id, $title, $callback, $screen = null, $context = 'advanced', $priority = 'default'): void {
    global $mock_meta_boxes;
    $mock_meta_boxes[$id] = ['title' => $title, 'callback' => $callback, 'screen' => $screen];
}
function add_management_page($page_title, $menu_title, $capability, $menu_slug, $callback = ''): string {
    global $mock_management_pages;
    $mock_management_pages[$menu_slug] = ['title' => $page_title, 'callback' => $callback];
    return $menu_slug;
}
function remove_menu_page(string $menu_slug): void {
    global $mock_removed_menus;
    $mock_removed_menus[] = $menu_slug;
}
function get_post_types(array $args = [], string $output = 'names'): array {
    return ['post' => 'post', 'page' => 'page'];
}
function post_type_supports(string $post_type, string $feature): bool { return true; }
function remove_post_type_support(string $post_type, string $feature): void {
    global $mock_removed_post_type_supports;
    $mock_removed_post_type_supports[] = [$post_type, $feature];
}
function get_current_screen() { return null; }
function wp_nonce_field($action = -1, $name = '_wpnonce', bool $referer = true, bool $echo = true): string {
    $html = '<input type="hidden" name="' . esc_attr((string)$name) . '" value="mock_nonce" />';
    if ($echo) echo $html;
    return $html;
}
function wp_verify_nonce($nonce, $action = -1) { return 1; }
function check_admin_referer($action = -1, string $query_arg = '_wpnonce') { return 1; }
function register_activation_hook(string $file, callable $cb): void {}
function wp_die($message = '', $title = '', $args = []): void {
    throw new RuntimeException('wp_die: ' . (is_string($message) ? $message : 'error'));
}

// ---------------------------------------------------------------------------
// Harness Helpers: Rank Math, Diagnostics, Worker Dispatcher & Self-Test
// ---------------------------------------------------------------------------
function tchp_harness_init_rank_math(string $mode): void {
    global $mock_options;
    if ($mode === 'none') {
        $mock_options['rank_math_modules'] = [];
        return;
    }
    if (!defined('RANK_MATH_VERSION')) {
        define('RANK_MATH_VERSION', '1.0.230');
    }
    if (!class_exists('RankMath', false)) {
        eval('class RankMath {}');
    }
    if ($mode === 'active_rich_snippet') {
        $mock_options['rank_math_modules'] = ['rich-snippet', 'sitemap'];
    } else {
        $mock_options['rank_math_modules'] = ['sitemap'];
    }
    if (!class_exists('\\RankMath\\Helper', false)) {
        eval('namespace RankMath; class Helper { public static function is_module_active($m) { return in_array($m, (array)\\get_option("rank_math_modules", []), true); } }');
    }
}

function tchp_harness_collect_registries(?int $post_id = null): array {
    global $mock_meta_registrations, $mock_meta_conflicts, $shortcode_tags;
    global $mock_block_patterns, $mock_block_pattern_categories, $mock_block_styles, $mock_editor_styles;
    global $mock_enqueued_styles, $mock_enqueued_scripts, $mock_rest_routes, $mock_theme_supports;

    $geo_facts = null;
    $schema_owner = null;
    if ($post_id !== null && function_exists('tchp_get_geo_facts')) {
        $geo_facts = tchp_get_geo_facts($post_id);
    }
    if ($post_id !== null && function_exists('tchp_should_render_theme_schema')) {
        $schema_owner = tchp_should_render_theme_schema($post_id) ? 'theme' : 'rank_math';
    }

    return [
        'post_meta_calls' => $mock_meta_registrations,
        'post_meta_conflicts' => $mock_meta_conflicts,
        'shortcodes' => array_keys($shortcode_tags),
        'block_patterns' => array_keys($mock_block_patterns),
        'block_pattern_details' => $mock_block_patterns,
        'block_pattern_categories' => array_keys($mock_block_pattern_categories),
        'block_styles' => array_keys($mock_block_styles),
        'editor_styles' => $mock_editor_styles,
        'enqueued_styles' => $mock_enqueued_styles,
        'enqueued_scripts' => $mock_enqueued_scripts,
        'rest_routes' => array_keys($mock_rest_routes),
        'theme_supports' => array_keys($mock_theme_supports),
        'geo_facts' => $geo_facts,
        'schema_owner' => $schema_owner,
    ];
}

function tchp_harness_analyze_html(string $html): array {
    $dup_ids = [];
    if ($html !== '' && preg_match_all('/\bid=(["\'])([^"\']+)\1/i', $html, $m)) {
        $counts = array_count_values($m[2]);
        foreach ($counts as $id => $cnt) {
            if ($cnt > 1) {
                $dup_ids[$id] = $cnt;
            }
        }
    }
    preg_match_all('/\bid=(["\'])article-faq\1/i', $html, $faq_matches);
    return [
        'duplicate_dom_ids' => $dup_ids,
        'article_faq_count' => count($faq_matches[0] ?? []),
    ];
}

function tchp_harness_prepare_worker(array $spec): array {
    global $mock_theme_dir, $mock_theme_uri, $mock_home_url;
    global $mock_posts, $mock_meta, $mock_options, $mock_terms, $mock_post_terms;
    global $mock_current_user_id, $mock_query_state, $wp_query, $wp_the_query, $post;
    global $mock_status_code, $mock_redirect, $mock_headers, $mock_php_errors, $mock_rest_routes, $mock_hooks;

    tchp_harness_reset_state();

    $abspath = !empty($spec['abspath'])
        ? rtrim((string)$spec['abspath'], '/\\') . DIRECTORY_SEPARATOR
        : TCHP_HARNESS_REPO_ROOT . DIRECTORY_SEPARATOR;
    if (!defined('ABSPATH')) {
        define('ABSPATH', $abspath);
    }

    $theme_dir_raw = (string)($spec['theme_dir'] ?? 'wp-content/themes/tchp');
    $theme_path = is_dir($theme_dir_raw) ? realpath($theme_dir_raw) : realpath(TCHP_HARNESS_REPO_ROOT . DIRECTORY_SEPARATOR . $theme_dir_raw);
    if (!$theme_path) {
        throw new RuntimeException("Theme dir not found: {$theme_dir_raw}");
    }
    $mock_theme_dir = $theme_path;
    $mock_theme_uri = (string)($spec['theme_uri'] ?? 'https://tochka-plavleniya.ru/wp-content/themes/tchp');
    $mock_home_url = (string)($spec['home_url'] ?? 'https://tochka-plavleniya.ru/');

    if (isset($spec['user_id'])) {
        $mock_current_user_id = (int)$spec['user_id'];
    }
    if (!empty($spec['options']) && is_array($spec['options'])) {
        $mock_options = array_merge($mock_options, $spec['options']);
    }

    // Rank Math mode before loading plugin/theme
    tchp_harness_init_rank_math((string)($spec['rank_math_mode'] ?? 'none'));

    // Request / $_SERVER / $_GET
    $req = is_array($spec['request'] ?? null) ? $spec['request'] : [];
    $_SERVER['REQUEST_URI'] = (string)($req['uri'] ?? '/');
    $_SERVER['REQUEST_METHOD'] = (string)($req['method'] ?? 'GET');
    if (!empty($req['get']) && is_array($req['get'])) {
        $_GET = $req['get'];
    }
    if (!empty($req['post']) && is_array($req['post'])) {
        $_POST = $req['post'];
    }

    // Terms setup
    if (!empty($spec['terms']) && is_array($spec['terms'])) {
        foreach ($spec['terms'] as $t) {
            $tid = (int)$t['term_id'];
            $mock_terms[$tid] = new WP_Term([
                'term_id' => $tid,
                'name' => (string)($t['name'] ?? ''),
                'slug' => (string)($t['slug'] ?? ''),
                'taxonomy' => (string)($t['taxonomy'] ?? 'category'),
                'description' => (string)($t['description'] ?? ''),
                'count' => (int)($t['count'] ?? 1),
            ]);
        }
    }

    // Posts setup
    $loop_posts = [];
    if (!empty($spec['posts']) && is_array($spec['posts'])) {
        foreach ($spec['posts'] as $p) {
            $pid = (int)$p['ID'];
            $obj = (object)[
                'ID' => $pid,
                'post_title' => (string)($p['post_title'] ?? ''),
                'post_content' => (string)($p['post_content'] ?? ''),
                'post_excerpt' => (string)($p['post_excerpt'] ?? ''),
                'post_name' => (string)($p['post_name'] ?? ('post-' . $pid)),
                'post_status' => (string)($p['post_status'] ?? 'publish'),
                'post_type' => (string)($p['post_type'] ?? 'post'),
                'post_author' => (int)($p['post_author'] ?? 42),
                'post_date' => (string)($p['post_date'] ?? '2026-08-10 12:00:00'),
                'post_modified' => (string)($p['post_modified'] ?? '2026-08-10 12:00:00'),
                'thumbnail_url' => (string)($p['thumbnail_url'] ?? ''),
            ];
            $mock_posts[$pid] = $obj;
            $loop_posts[] = $obj;

            if (!empty($p['meta']) && is_array($p['meta'])) {
                foreach ($p['meta'] as $mk => $mv) {
                    $mock_meta[$pid][$mk] = $mv;
                }
            }
            if (!empty($p['categories']) && is_array($p['categories'])) {
                foreach ($p['categories'] as $cat) {
                    if (is_array($cat)) {
                        $tid = (int)$cat['term_id'];
                        $mock_terms[$tid] = new WP_Term([
                            'term_id' => $tid,
                            'name' => (string)$cat['name'],
                            'slug' => (string)$cat['slug'],
                            'taxonomy' => 'category',
                            'description' => (string)($cat['description'] ?? ''),
                        ]);
                        $mock_post_terms[$pid]['category'][] = $tid;
                    } else {
                        $mock_post_terms[$pid]['category'][] = (int)$cat;
                    }
                }
            }
            if (!empty($p['tags']) && is_array($p['tags'])) {
                foreach ($p['tags'] as $tg) {
                    if (is_array($tg)) {
                        $tid = (int)$tg['term_id'];
                        $mock_terms[$tid] = new WP_Term([
                            'term_id' => $tid,
                            'name' => (string)$tg['name'],
                            'slug' => (string)$tg['slug'],
                            'taxonomy' => 'post_tag',
                            'description' => (string)($tg['description'] ?? ''),
                        ]);
                        $mock_post_terms[$pid]['post_tag'][] = $tid;
                    } else {
                        $mock_post_terms[$pid]['post_tag'][] = (int)$tg;
                    }
                }
            }
        }
    }

    // Query state setup
    foreach ($mock_query_state as $k => $v) {
        if (array_key_exists($k, $req)) {
            $mock_query_state[$k] = $req[$k];
        }
    }
    if (!empty($req['queried_term_id']) && isset($mock_terms[(int)$req['queried_term_id']])) {
        $mock_query_state['queried_object'] = $mock_terms[(int)$req['queried_term_id']];
        $mock_query_state['queried_object_id'] = (int)$req['queried_term_id'];
    } elseif (!empty($req['queried_object_id']) && isset($mock_posts[(int)$req['queried_object_id']])) {
        $mock_query_state['queried_object'] = $mock_posts[(int)$req['queried_object_id']];
        $mock_query_state['queried_object_id'] = (int)$req['queried_object_id'];
    } elseif (!empty($loop_posts)) {
        $mock_query_state['queried_object'] = $loop_posts[0];
        if (empty($mock_query_state['queried_object_id'])) {
            $mock_query_state['queried_object_id'] = (int)$loop_posts[0]->ID;
        }
    }

    $wp_query = new WP_Query([
        '_posts' => $loop_posts,
        '_found_posts' => (int)($req['found_posts'] ?? count($loop_posts)),
    ]);
    $wp_the_query = $wp_query;
    $post = $loop_posts[0] ?? null;

    // Capture PHP warnings/notices/errors cleanly
    set_error_handler(static function (int $errno, string $errstr, string $errfile, int $errline) use (&$mock_php_errors): bool {
        $mock_php_errors[] = [
            'errno' => $errno,
            'message' => $errstr,
            'file' => $errfile,
            'line' => $errline,
        ];
        return true;
    });

    $GLOBALS['__tchp_emitted'] = false;
    $emit_json = static function (array $payload): void {
        if (!empty($GLOBALS['__tchp_emitted'])) return;
        $GLOBALS['__tchp_emitted'] = true;
        echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    };

    // Shutdown exit-trap: ensures `exit;` in `init` or `template_redirect` emits valid JSON!
    ob_start();
    register_shutdown_function(static function () use ($emit_json): void {
        if (!empty($GLOBALS['__tchp_emitted'])) return;
        global $mock_status_code, $mock_redirect, $mock_headers, $mock_php_errors, $mock_query_state;
        $body = ob_get_level() > 0 ? (string)ob_get_clean() : '';
        $last_err = error_get_last();
        if ($last_err && in_array($last_err['type'], [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR, E_USER_ERROR], true)) {
            $mock_php_errors[] = $last_err;
        }
        $code = $mock_status_code;
        if ($code === null) {
            $http_code = http_response_code();
            $code = is_int($http_code) && $http_code > 0 ? $http_code : 200;
        }
        $diag = tchp_harness_analyze_html($body);
        $diag['errors'] = $mock_php_errors;
        $headers = array_values(array_unique(array_merge(headers_list(), $mock_headers)));
        $emit_json([
            'status_code' => $code,
            'headers' => $headers,
            'redirect' => $mock_redirect,
            'body' => $body,
            'registries' => tchp_harness_collect_registries((int)($mock_query_state['queried_object_id'] ?? 0) ?: null),
            'diagnostics' => $diag,
        ]);
    });

    $load_plugin = $spec['load_plugin'] ?? true;
    $plugin_file = $load_plugin
        ? (TCHP_HARNESS_REPO_ROOT . DIRECTORY_SEPARATOR . 'wp-content' . DIRECTORY_SEPARATOR . 'plugins' . DIRECTORY_SEPARATOR . 'tchp-content' . DIRECTORY_SEPARATOR . 'tchp-content.php')
        : null;
    $load_theme_functions = $spec['load_theme_functions'] ?? true;
    $theme_functions = $load_theme_functions ? ($mock_theme_dir . DIRECTORY_SEPARATOR . 'functions.php') : null;

    return [
        'spec' => $spec,
        'loop_posts' => $loop_posts,
        'plugin_file' => $plugin_file,
        'theme_functions' => $theme_functions,
        'emit_json' => $emit_json,
    ];
}

function tchp_harness_execute_actions(array &$ctx): ?string {
    global $mock_theme_dir, $mock_posts, $mock_meta, $mock_status_code, $mock_redirect, $mock_headers;
    global $mock_php_errors, $mock_rest_routes;

    $spec = $ctx['spec'];
    $loop_posts = $ctx['loop_posts'];
    $emit_json = $ctx['emit_json'];
    $action = (string)($spec['action'] ?? 'inspect_registries');

    // Lifecycle hooks (unless action is init_route where init itself may call exit;)
    do_action('after_setup_theme');
    if ($action === 'init_route') {
        do_action('init');
        // If init didn't exit, fall through to normal response
        $body = ob_get_clean();
        $emit_json([
            'status_code' => $mock_status_code ?? 404,
            'headers' => array_values(array_unique(array_merge(headers_list(), $mock_headers))),
            'redirect' => $mock_redirect,
            'body' => (string)$body,
            'registries' => tchp_harness_collect_registries(),
            'diagnostics' => ['duplicate_dom_ids' => [], 'article_faq_count' => 0, 'errors' => $mock_php_errors],
        ]);
        $ctx['done'] = true;
        return null;
    }

    do_action('init');
    do_action('wp_enqueue_scripts');
    do_action('rest_api_init');
    do_action('admin_init');

    $extra_result = null;
    $tpl_to_include = null;
    if ($action === 'template_redirect') {
        do_action('template_redirect');
    } elseif ($action === 'render_template') {
        $tpl = (string)($spec['template'] ?? 'single.php');
        $tpl_path = $mock_theme_dir . DIRECTORY_SEPARATOR . $tpl;
        if (!file_exists($tpl_path)) {
            throw new RuntimeException("Template not found: {$tpl_path}");
        }
        $tpl_to_include = $tpl_path;
    } elseif ($action === 'rest_dispatch') {
        global $registered_post_meta;
        $payload = is_array($spec['payload'] ?? null) ? $spec['payload'] : [];
        $pid = (int)($payload['post_id'] ?? ($loop_posts[0]->ID ?? 101));
        $req_obj = new WP_REST_Request('POST', "/wp/v2/posts/{$pid}");
        foreach (($payload['body'] ?? $payload) as $k => $v) {
            $req_obj->set_param($k, $v);
        }
        $pre_res = apply_filters('rest_pre_dispatch', null, null, $req_obj);
        if (is_wp_error($pre_res)) {
            $extra_result = ['ok' => false, 'status' => $pre_res->data['status'] ?? 400, 'code' => $pre_res->code, 'message' => $pre_res->message];
        } else {
            $prepared = new stdClass();
            $prep_res = apply_filters('rest_pre_insert_post', $prepared, $req_obj);
            if (is_wp_error($prep_res)) {
                $extra_result = ['ok' => false, 'status' => $prep_res->data['status'] ?? 400, 'code' => $prep_res->code, 'message' => $prep_res->message];
            } else {
                $req_meta = $req_obj->get_param('meta');
                $post_type = isset($mock_posts[$pid]) ? (string)($mock_posts[$pid]->post_type ?? 'post') : 'post';
                $sanitized_meta = [];
                $meta_err = null;
                if (is_array($req_meta)) {
                    foreach ($req_meta as $mk => $mv) {
                        $mk_str = (string)$mk;
                        $meta_reg = $registered_post_meta[$post_type][$mk_str]
                            ?? $registered_post_meta[''][$mk_str]
                            ?? null;
                        if (is_array($meta_reg)) {
                            if (!empty($meta_reg['auth_callback']) && is_callable($meta_reg['auth_callback'])) {
                                $allowed = (bool)call_user_func(
                                    $meta_reg['auth_callback'],
                                    true,
                                    $mk_str,
                                    $pid,
                                    get_current_user_id(),
                                    'edit_post_meta',
                                    []
                                );
                                if (!$allowed) {
                                    $meta_err = [
                                        'ok' => false,
                                        'status' => 403,
                                        'code' => 'rest_cannot_edit',
                                        'message' => "Forbidden to edit meta field {$mk_str}",
                                    ];
                                    break;
                                }
                            }
                            if (!empty($meta_reg['validate_callback']) && is_callable($meta_reg['validate_callback'])) {
                                $vres = call_user_func($meta_reg['validate_callback'], $mv, $req_obj, $mk_str);
                                if (is_wp_error($vres)) {
                                    $meta_err = [
                                        'ok' => false,
                                        'status' => $vres->data['status'] ?? 400,
                                        'code' => $vres->code ?: 'rest_invalid_param',
                                        'message' => $vres->message,
                                    ];
                                    break;
                                }
                                if ($vres === false) {
                                    $meta_err = [
                                        'ok' => false,
                                        'status' => 400,
                                        'code' => 'rest_invalid_param',
                                        'message' => "Invalid meta field {$mk_str}",
                                    ];
                                    break;
                                }
                            }
                            if (!empty($meta_reg['sanitize_callback']) && is_callable($meta_reg['sanitize_callback'])) {
                                $mv = call_user_func($meta_reg['sanitize_callback'], $mv);
                            }
                        }
                        $sanitized_meta[$mk_str] = $mv;
                    }
                }
                if ($meta_err !== null) {
                    $extra_result = $meta_err;
                } else {
                    foreach ($sanitized_meta as $mk => $mv) {
                        update_post_meta($pid, $mk, $mv);
                    }
                    $req_content = $req_obj->get_param('post_content');
                    if ($req_content !== null && isset($mock_posts[$pid])) {
                        $mock_posts[$pid]->post_content = (string)$req_content;
                    }
                    $req_title = $req_obj->get_param('post_title');
                    if ($req_title !== null && isset($mock_posts[$pid])) {
                        $mock_posts[$pid]->post_title = (string)$req_title;
                    }
                    do_action('rest_after_insert_post', $mock_posts[$pid], $req_obj, false);
                    $extra_result = [
                        'ok' => true,
                        'status' => 200,
                        'meta' => $mock_meta[$pid] ?? [],
                        'hash' => function_exists('tchp_calculate_article_hash') ? tchp_calculate_article_hash($pid) : '',
                        'editorial' => function_exists('tchp_get_editorial_data') ? tchp_get_editorial_data($pid) : null,
                    ];
                }
            }
        }
    } elseif ($action === 'rest_verify') {
        $payload = is_array($spec['payload'] ?? null) ? $spec['payload'] : [];
        $pid = (int)($payload['post_id'] ?? ($loop_posts[0]->ID ?? 101));
        $route = $mock_rest_routes['tchp/v1/posts/(?P<id>\d+)/verify'] ?? null;
        if (!$route) {
            throw new RuntimeException('Verify REST route not registered');
        }
        $req_obj = new WP_REST_Request('POST', "/tchp/v1/posts/{$pid}/verify");
        $req_obj->set_param('id', $pid);
        if (array_key_exists('expected_hash', $payload)) {
            $req_obj->set_param('expected_hash', $payload['expected_hash']);
        }
        $perm_ok = true;
        if (!empty($route['permission_callback']) && is_callable($route['permission_callback'])) {
            $perm_ok = (bool)$route['permission_callback']($req_obj);
        }
        if (!$perm_ok) {
            $extra_result = ['ok' => false, 'status' => 403, 'code' => 'rest_forbidden'];
        } else {
            $resp = $route['callback']($req_obj);
            if (is_wp_error($resp)) {
                $extra_result = [
                    'ok' => false,
                    'status' => $resp->data['status'] ?? 400,
                    'code' => $resp->code,
                    'message' => $resp->message,
                    'data' => $resp->data,
                    'meta' => $mock_meta[$pid] ?? [],
                ];
            } else {
                $extra_result = [
                    'ok' => true,
                    'status' => $resp->status ?? 200,
                    'data' => $resp->data,
                    'meta' => $mock_meta[$pid] ?? [],
                ];
            }
        }
    } elseif ($action === 'shortcode_matrix') {
        $raw = (string)($spec['content'] ?? '');
        $filtered = apply_filters('the_content', $raw);
        $toc = [];
        $dups = [];
        if (!empty($spec['process_anchors']) && function_exists('tchp_process_article_anchors')) {
            $filtered = tchp_process_article_anchors($filtered, $toc, $dups);
        }
        echo $filtered;
        $extra_result = [
            'toc' => $toc,
            'detected_duplicates' => $dups,
        ];
    } elseif ($action === 'contract_checks') {
        $pid = (int)($loop_posts[0]->ID ?? 101);
        $aff_sample = '<p>Купить <a href="https://aliexpress.com/item/123.html">Паяльник</a> и <a href="https://ozon.ru/product/456" rel="noopener">Флюс</a> и <a href="https://tochka-plavleniya.ru/">Статья</a></p>';
        $aff_filtered = apply_filters('the_content', $aff_sample);
        $aff_direct = function_exists('tchp_filter_affiliate_links') ? tchp_filter_affiliate_links($aff_sample) : '';
        $rest_endpoints_guest = apply_filters('rest_endpoints', ['/wp/v2/users' => [], '/wp/v2/users/(?P<id>[\d]+)' => [], '/wp/v2/posts' => []]);
        $rm_sample = [
            ['@type' => 'TechArticle', 'headline' => 'Тест'],
        ];
        $rm_enriched = apply_filters('rank_math/json_ld', $rm_sample, null);
        $hash_vec = function_exists('tchp_calculate_article_hash') ? tchp_calculate_article_hash([
            'title' => 'Руководство по монтажу',
            'content_html' => '<p>Текст статьи</p>',
            'excerpt' => 'Лид статьи',
            'tools' => [['name' => 'Паяльник T12', 'model' => 'T12-D24', 'purpose' => 'Монтаж']],
            'faq' => [['q' => 'Температура?', 'a' => '230 °C']],
            'sources' => [['title' => 'ГОСТ 21931-76', 'standard' => 'ГОСТ', 'url' => 'https://gost.ru']],
            'solder_alloy' => 'pos61',
            'temp_data' => ['kind' => 'joint_temperature', 'range' => '210–230 °C', 'peak' => '245 °C'],
            'standard_data' => ['standard' => 'IPC-A-610G', 'class' => 'КЛАСС 2', 'description' => 'Электронные изделия'],
        ]) : '';
        $extra_result = [
            'comments_open' => comments_open($pid),
            'pings_open' => pings_open($pid),
            'comments_array' => apply_filters('comments_array', ['dummy'], $pid),
            'rest_endpoints_guest_keys' => array_keys((array)$rest_endpoints_guest),
            'affiliate_the_content' => $aff_filtered,
            'affiliate_direct' => $aff_direct,
            'rank_math_enriched' => $rm_enriched,
            'parity_hash' => $hash_vec,
            'post_hash' => function_exists('tchp_calculate_article_hash') ? tchp_calculate_article_hash($pid) : '',
            'theme_schema_html' => function_exists('tchp_render_wp_article_schema') ? tchp_render_wp_article_schema($pid) : '',
        ];
    }

    $ctx['extra_result'] = $extra_result;
    return $tpl_to_include;
}

function tchp_harness_finish_worker(array $ctx): void {
    if (!empty($ctx['done'])) {
        return;
    }
    global $mock_status_code, $mock_redirect, $mock_headers, $mock_php_errors, $mock_query_state;
    $body = (string)ob_get_clean();
    $code = $mock_status_code;
    if ($code === null) {
        $http_code = http_response_code();
        $code = is_int($http_code) && $http_code > 0 ? $http_code : 200;
    }
    $diag = tchp_harness_analyze_html($body);
    $diag['errors'] = $mock_php_errors;

    $emit_json = $ctx['emit_json'];
    $emit_json([
        'status_code' => $code,
        'headers' => array_values(array_unique(array_merge(headers_list(), $mock_headers))),
        'redirect' => $mock_redirect,
        'body' => $body,
        'result' => $ctx['extra_result'] ?? null,
        'registries' => tchp_harness_collect_registries((int)($mock_query_state['queried_object_id'] ?? 0) ?: null),
        'diagnostics' => $diag,
    ]);
}

function tchp_harness_self_test(): int {
    $passed = 0;
    $total = 0;
    $check = static function (string $name, bool $cond) use (&$passed, &$total): void {
        $total++;
        if ($cond) {
            $passed++;
            echo "  [PASS] {$name}\n";
        } else {
            echo "  [FAIL] {$name}\n";
        }
    };

    echo "wp_harness.php --self-test\n";
    tchp_harness_reset_state();

    // 1. Priority-sorted hooks + remove_filter
    add_filter('test_prio', static fn($s) => $s . '-20', 20);
    add_filter('test_prio', static fn($s) => $s . '-5', 5);
    $cb10 = static fn($s) => $s . '-10';
    add_filter('test_prio', $cb10, 10);
    $check('Hooks execute in ascending priority order', apply_filters('test_prio', 'start') === 'start-5-10-20');
    remove_filter('test_prio', $cb10, 10);
    $check('remove_filter removes exact callback', apply_filters('test_prio', 'start') === 'start-5-20');

    // 2. Nested shortcodes + [[escaped]] + wp_kses_post
    add_shortcode('outer_box', static fn($atts, $content = '') => '<div class="outer">' . do_shortcode((string)$content) . '</div>');
    add_shortcode('inner_badge', static fn($atts) => '<span>' . esc_html($atts['label'] ?? '') . '</span>');
    $sc_out = do_shortcode('[outer_box][inner_badge label="OK"][/outer_box] [[inner_badge label="esc"]]');
    $check('Nested and escaped shortcodes render accurately', $sc_out === '<div class="outer"><span>OK</span></div> [inner_badge label="esc"]');
    $xss_out = wp_kses_post('<p onclick="alert(1)">Hi</p><script>alert(1)</script><a href="javascript:alert(1)">bad</a>');
    $check('wp_kses_post strips script/on*/javascript:', strpos($xss_out, '<script') === false && strpos($xss_out, 'onclick') === false && strpos($xss_out, 'javascript:') === false);

    // 3. register_post_meta collision tracking
    register_post_meta('post', 'tchp_faq_items', ['type' => 'array', 'single' => true]);
    register_post_meta('post', 'tchp_faq_items', ['type' => 'string', 'single' => true]);
    global $mock_meta_conflicts;
    $check('register_post_meta records type conflict', count($mock_meta_conflicts) === 1 && $mock_meta_conflicts[0]['meta_key'] === 'tchp_faq_items');

    // 4. WP_Query Loop
    $q = new WP_Query(['_posts' => [(object)['ID' => 77, 'post_title' => 'Alpha']]]);
    $titles = [];
    while ($q->have_posts()) {
        $q->the_post();
        $titles[] = get_the_title();
    }
    $q->reset_postdata();
    $check('WP_Query Loop iterates posts and sets global $post', $titles === ['Alpha']);

    // 5. Subprocess shutdown exit-trap on simulated 301 redirect & llms.txt from theme4
    $php_bin = PHP_BINARY;
    $self_file = __FILE__;

    $run_sub = static function (array $payload) use ($php_bin, $self_file): array {
        $tmp = tempnam(sys_get_temp_dir(), 'tchp_req_');
        file_put_contents($tmp, json_encode($payload));
        $cmd = escapeshellarg($php_bin) . ' ' . escapeshellarg($self_file) . ' --request-file=' . escapeshellarg($tmp);
        $raw = (string)shell_exec($cmd);
        @unlink($tmp);
        return json_decode($raw, true) ?: [];
    };

    $res_301 = $run_sub([
        'theme_dir' => 'theme4',
        'load_plugin' => false,
        'action' => 'template_redirect',
        'request' => ['uri' => '/category.php', 'get' => ['slug' => 'start']],
    ]);
    $check('Shutdown exit-trap captures 301 redirect JSON cleanly', ($res_301['status_code'] ?? 0) === 301 && !empty($res_301['redirect']['url']));

    $res_llms = $run_sub([
        'theme_dir' => 'theme4',
        'load_plugin' => false,
        'action' => 'init_route',
        'request' => ['uri' => '/llms.txt'],
    ]);
    $check('Shutdown exit-trap captures llms.txt exit cleanly', ($res_llms['status_code'] ?? 0) === 200 && strpos((string)($res_llms['body'] ?? ''), 'ТОЧКА ПЛАВЛЕНИЯ') !== false);

    // 6. Meta auth_callback (403), validate_callback (400), sanitize_callback via rest_dispatch
    $res_auth_403 = $run_sub([
        'theme_dir' => 'theme4',
        'load_plugin' => true,
        'user_id' => 0,
        'action' => 'rest_dispatch',
        'posts' => [['ID' => 101, 'post_title' => 'T', 'post_content' => '<p>C</p>']],
        'payload' => ['post_id' => 101, 'body' => ['meta' => ['tchp_reviewed_content_hash' => 'forged']]],
    ]);
    $check('rest_dispatch enforces meta auth_callback -> 403', ($res_auth_403['result']['ok'] ?? true) === false && ($res_auth_403['result']['status'] ?? 0) === 403);

    $res_val_400 = $run_sub([
        'theme_dir' => 'theme4',
        'load_plugin' => true,
        'user_id' => 42,
        'action' => 'rest_dispatch',
        'posts' => [['ID' => 101, 'post_title' => 'T', 'post_content' => '<p>C</p>']],
        'payload' => ['post_id' => 101, 'body' => ['meta' => ['tchp_difficulty' => 'INVALID_LEVEL']]],
    ]);
    $check('rest_dispatch enforces meta validate_callback -> 400', ($res_val_400['result']['ok'] ?? true) === false && ($res_val_400['result']['status'] ?? 0) === 400);

    $res_san_200 = $run_sub([
        'theme_dir' => 'theme4',
        'load_plugin' => true,
        'user_id' => 42,
        'action' => 'rest_dispatch',
        'posts' => [['ID' => 101, 'post_title' => 'T', 'post_content' => '<p>C</p>']],
        'payload' => ['post_id' => 101, 'body' => ['meta' => ['tchp_content_id' => '  <b>id-42</b>  ']]],
    ]);
    $check('rest_dispatch applies meta sanitize_callback', ($res_san_200['result']['ok'] ?? false) === true && ($res_san_200['result']['meta']['tchp_content_id'] ?? '') === 'id-42');

    // 7. mbstring UTF-8 polyfills (mb_strlen, mb_substr, mb_strtolower)
    $check(
        'mbstring UTF-8 polyfills work on Cyrillic strings',
        mb_strlen('Пайка', 'UTF-8') === 5
            && mb_substr('Пайка', 1, 3, 'UTF-8') === 'айк'
            && mb_strtolower('ПАЙКА', 'UTF-8') === 'пайка'
    );

    echo "Summary: {$passed}/{$total} passed.\n";
    return ($passed === $total) ? 0 : 1;
}

// ---------------------------------------------------------------------------
// CLI Entrypoint (unless included as a library by another PHP script)
// ---------------------------------------------------------------------------
if (PHP_SAPI === 'cli' && realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === realpath(__FILE__)) {
    $args = $_SERVER['argv'] ?? [];
    if (in_array('--self-test', $args, true)) {
        exit(tchp_harness_self_test());
    }

    $req_file = null;
    foreach ($args as $a) {
        if (str_starts_with($a, '--request-file=')) {
            $req_file = substr($a, strlen('--request-file='));
        }
    }
    $raw_input = $req_file && file_exists($req_file)
        ? (string)file_get_contents($req_file)
        : (string)stream_get_contents(STDIN);

    $spec = json_decode($raw_input, true);
    if (!is_array($spec)) {
        fwrite(STDERR, "Invalid JSON input to wp_harness.php\n");
        exit(2);
    }
    $__ctx = tchp_harness_prepare_worker($spec);
    if (!empty($__ctx['plugin_file']) && file_exists($__ctx['plugin_file'])) {
        require_once $__ctx['plugin_file'];
    }
    if (!empty($__ctx['theme_functions']) && file_exists($__ctx['theme_functions'])) {
        require_once $__ctx['theme_functions'];
    }
    $__tpl = tchp_harness_execute_actions($__ctx);
    if ($__tpl !== null) {
        include $__tpl;
    }
    tchp_harness_finish_worker($__ctx);
    exit(0);
}
