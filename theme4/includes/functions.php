<?php
/**
 * functions.php — Вспомогательные функции темы «Точка Плавления»
 */

if (!function_exists('e')) {
    function e($str): string {
        return htmlspecialchars((string)$str, ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }
}

if (!function_exists('esc_url')) {
    function esc_url($url): string {
        return htmlspecialchars((string)$url, ENT_QUOTES, 'UTF-8');
    }
}

if (!function_exists('esc_html')) {
    function esc_html($text): string {
        return htmlspecialchars((string)$text, ENT_QUOTES, 'UTF-8');
    }
}

if (!function_exists('esc_attr')) {
    function esc_attr($text): string {
        return htmlspecialchars((string)$text, ENT_QUOTES, 'UTF-8');
    }
}

if (!function_exists('render_tag')) {
    function render_tag($tag_key, $tag_name, $active_tag = '') {
        $is_active = ($active_tag === $tag_key || ($active_tag === '' && $tag_key === 'all')) ? 'active' : '';
        $href = $tag_key === 'all' ? '/' : "/?tag={$tag_key}";
        echo "<a href='{$href}' class='pill {$is_active}' data-filter='{$tag_key}'>{$tag_name}</a>";
    }
}

if (!function_exists('paginate')) {
    /**
     * Вычислить массив данных для пагинации (по 6 статей на страницу)
     */
    function paginate(array $items, int $per_page = 6, int $page = 1): array {
        $total = count($items);
        $total_pages = (int) ceil($total / $per_page);
        $page = max(1, min($page, max(1, $total_pages)));
        $offset = ($page - 1) * $per_page;
        return [
            'items'       => array_slice($items, $offset, $per_page),
            'total'       => $total,
            'total_pages' => $total_pages,
            'current'     => $page,
        ];
    }
}

if (!function_exists('render_pagination')) {
    /**
     * Отрисовка пагинации с сохранением всех GET-параметров (tag, s)
     */
    function render_pagination(array $paginated, string $base_url = '/'): string {
        if ($paginated['total_pages'] <= 1) return '';
        
        // Preserve active query params (tag, s)
        $queryParams = $_GET;
        
        $html = '<nav class="pagination">';
        
        // Prev button
        if ($paginated['current'] > 1) {
            $prev = $paginated['current'] - 1;
            $queryParams['page'] = $prev;
            $link = $base_url . '?' . http_build_query($queryParams);
            $html .= "<a href=\"" . e($link) . "\" class=\"page-btn nav-btn\">← Назад</a>";
        }
        
        for ($i = 1; $i <= $paginated['total_pages']; $i++) {
            $active = ($i === $paginated['current']) ? ' active' : '';
            $queryParams['page'] = $i;
            $link = $base_url . '?' . http_build_query($queryParams);
            $html .= "<a href=\"" . e($link) . "\" class=\"page-btn{$active}\">{$i}</a>";
        }
        
        // Next button
        if ($paginated['current'] < $paginated['total_pages']) {
            $next = $paginated['current'] + 1;
            $queryParams['page'] = $next;
            $link = $base_url . '?' . http_build_query($queryParams);
            $html .= "<a href=\"" . e($link) . "\" class=\"page-btn nav-btn\">Вперед →</a>";
        }
        
        $html .= '</nav>';
        return $html;
    }
}

if (!function_exists('get_card_icon')) {
    function get_card_icon(string $icon): string {
        $icons = [
            'thermometer' => '<svg width="44" height="44" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round"><path d="M12 2v14M12 16a4 4 0 1 1-4 4h8a4 4 0 0 1-4-4z"/></svg>',
            'tools'       => '<svg width="44" height="44" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round"><path d="M14.7 6.3a1 1 0 000 1.4l1.6 1.6a1 1 0 001.4 0l3.77-3.77a6 6 0 01-7.94 7.94l-6.91 6.91a2.12 2.12 0 01-3-3l6.91-6.91a6 6 0 017.94-7.94l-3.76 3.76z"/></svg>',
            'chip'        => '<svg width="44" height="44" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round"><rect x="7" y="7" width="10" height="10" rx="2"/><path d="M9 2v2M15 2v2M9 20v2M15 20v2M2 9h2M2 15h2M20 9h2M20 15h2"/></svg>',
            'drop'        => '<svg width="44" height="44" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round"><path d="M12 2C12 2 5 9.5 5 14a7 7 0 0 0 14 0c0-4.5-7-12-7-12z"/></svg>',
            'board'       => '<svg width="44" height="44" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round"><rect x="3" y="5" width="18" height="14" rx="2"/><polyline points="7,9 11,9 11,13 15,13"/></svg>',
        ];
        return $icons[$icon] ?? $icons['chip'];
    }
}

if (!function_exists('get_avatar_char')) {
    function get_avatar_char(string $name): string {
        if (empty($name)) return 'Т';
        if (function_exists('mb_substr')) {
            return mb_substr($name, 0, 1);
        }
        if (preg_match('/./u', $name, $match)) {
            return $match[0];
        }
        return substr($name, 0, 1);
    }
}

if (!function_exists('safe_strtoupper')) {
    function safe_strtoupper($str): string {
        return function_exists('mb_strtoupper') ? mb_strtoupper((string)$str) : strtoupper((string)$str);
    }
}

if (!function_exists('get_reading_time')) {
    function get_reading_time(string $text, int $wpm = 180): int {
        $clean_text = strip_tags($text);
        $word_count = count(preg_split('/\s+/u', trim($clean_text), -1, PREG_SPLIT_NO_EMPTY));
        return max(3, (int) ceil($word_count / $wpm));
    }
}

if (!function_exists('render_article_schema')) {
    function render_article_schema(array $article, array $faq = []): string {
        $slug = $article['slug'] ?? 'post';
        $post_id = $article['id'] ?? 0;
        if (function_exists('tchp_get_article_url')) {
            $raw_url = tchp_get_article_url($slug, $post_id);
            if (str_starts_with($raw_url, 'http://') || str_starts_with($raw_url, 'https://')) {
                $url = $raw_url;
            } else {
                $url = "https://tochka-plavleniya.ru" . (str_starts_with($raw_url, '/') ? $raw_url : '/' . $raw_url);
            }
        } else {
            $url = "https://tochka-plavleniya.ru/" . urlencode($slug) . "/";
        }
        $date_pub = !empty($article['date']) ? $article['date'] : gmdate('Y-m-d');
        $date_mod = !empty($article['date_modified']) ? $article['date_modified'] : $date_pub;
        $author_name = $article['author'] ?? 'Редакция «Точка Плавления»';
        $is_org = str_contains($author_name, 'Редакция') || empty($article['author']);
        $author_schema = [
            "@type" => $is_org ? "Organization" : "Person",
            "name"  => $author_name,
        ];
        if (!$is_org) {
            if (!empty($article['author_job_title'])) {
                $author_schema["jobTitle"] = $article['author_job_title'];
            }
            $author_schema["worksFor"] = [
                "@type" => "Organization",
                "name"  => "Точка Плавления // ТЧП",
                "url"   => "https://tochka-plavleniya.ru/"
            ];
        }
        $graph = [
            [
                "@type" => "TechArticle",
                "@id" => $url . "#article",
                "headline" => $article['title'] ?? '',
                "description" => $article['excerpt'] ?? '',
                "inLanguage" => "ru",
                "datePublished" => $date_pub,
                "dateModified" => $date_mod,
                "author" => $author_schema,
                "publisher" => [
                    "@type" => "Organization",
                    "name" => "Точка Плавления",
                    "url" => "https://tochka-plavleniya.ru/"
                ],
                "mainEntityOfPage" => $url,
                "proficiencyLevel" => $article['difficulty'] ?? "Expert / PRO"
            ],
            [
                "@type" => "BreadcrumbList",
                "itemListElement" => [
                    [
                        "@type" => "ListItem",
                        "position" => 1,
                        "name" => "Главная",
                        "item" => "https://tochka-plavleniya.ru/"
                    ],
                    [
                        "@type" => "ListItem",
                        "position" => 2,
                        "name" => "Статьи",
                        "item" => "https://tochka-plavleniya.ru/articles/"
                    ],
                    [
                        "@type" => "ListItem",
                        "position" => 3,
                        "name" => $article['title'] ?? '',
                        "item" => $url
                    ]
                ]
            ]
        ];

        if (!empty($faq)) {
            $faqItems = [];
            foreach ($faq as $q => $a) {
                $faqItems[] = [
                    "@type" => "Question",
                    "name" => $q,
                    "acceptedAnswer" => [
                        "@type" => "Answer",
                        "text" => $a
                    ]
                ];
            }
            $graph[] = [
                "@type" => "FAQPage",
                "mainEntity" => $faqItems
            ];
        }

        if ($slug === 'temperaturnye-profili') {
            $graph[] = [
                "@type" => "HowTo",
                "@id" => $url . "#howto",
                "name" => "Настройка 4 фаз термопрофиля пайки BGA и SMD компонентов",
                "description" => "Пошаговый инженерный регламент пайки без коробления текстолита и деламинации.",
                "step" => [
                    ["@type" => "HowToStep", "name" => "Preheat (Преднагрев)", "text" => "Плавный подъем температуры со скоростью 1–3 °C/с до 150 °C для предотвращения термоудара."],
                    ["@type" => "HowToStep", "name" => "Soak (Активация флюса)", "text" => "Выдержка 60–120 секунд при 150–200 °C для выпаривания растворителей флюса и выравнивания градиента."],
                    ["@type" => "HowToStep", "name" => "Reflow (Плавление припоя)", "text" => "Пиковый нагрев до 235–245 °C с выдержкой Time Above Liquidus (TAL) 30–60 секунд."],
                    ["@type" => "HowToStep", "name" => "Cooling (Контролируемое охлаждение)", "text" => "Снижение температуры со скоростью 2–4 °C/с для формирования мелкозернистой структуры галтели."]
                ]
            ];
        }

        $json = json_encode([
            "@context" => "https://schema.org",
            "@graph" => $graph
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);


        return "<script type=\"application/ld+json\">\n" . $json . "\n</script>";
    }
}

/**
 * Фильтр для автоматического добавления rel="sponsored nofollow noopener" к партнёрским ссылкам (347-ФЗ)
 */
if (!function_exists('tchp_filter_affiliate_links')) {
    function tchp_filter_affiliate_links(string $content): string {
        if (empty($content)) return $content;

        $affiliate_domains = ['aliexpress.com', 'ya.cc', 'market.yandex.ru', 'ozon.ru', 'megamarket.ru'];
        $required_rel = ['sponsored', 'nofollow', 'noopener'];

        return (string) preg_replace_callback(
            '/<a\b[^>]*>/i',
            function ($matches) use ($affiliate_domains, $required_rel) {
                $tag = $matches[0];
                if (!preg_match('/\bhref\s*=\s*(?:"([^"]*)"|\'([^\']*)\'|([^\s"\'=<>`]+))/i', $tag, $href_match)) {
                    return $tag;
                }
                $raw_href = $href_match[1] !== '' ? $href_match[1] : ($href_match[2] ?? ($href_match[3] ?? ''));
                $href = html_entity_decode($raw_href, ENT_QUOTES | ENT_HTML5, 'UTF-8');
                $host = parse_url($href, PHP_URL_HOST);
                if (!is_string($host) || $host === '') {
                    return $tag;
                }
                $host = rtrim(strtolower($host), '.');

                $is_affiliate = false;
                foreach ($affiliate_domains as $domain) {
                    if ($host === $domain || (strlen($host) > strlen($domain) && substr($host, -(strlen($domain) + 1)) === '.' . $domain)) {
                        $is_affiliate = true;
                        break;
                    }
                }
                if (!$is_affiliate) {
                    return $tag;
                }

                if (preg_match('/\brel\s*=\s*(?:"([^"]*)"|\'([^\']*)\'|([^\s"\'=<>`]+))/i', $tag, $rel_match)) {
                    $existing_raw = $rel_match[1] !== '' ? $rel_match[1] : ($rel_match[2] ?? ($rel_match[3] ?? ''));
                    $tokens = preg_split('/\s+/', trim($existing_raw), -1, PREG_SPLIT_NO_EMPTY) ?: [];
                    $seen = array_map('strtolower', $tokens);
                    foreach ($required_rel as $req) {
                        if (!in_array($req, $seen, true)) {
                            $tokens[] = $req;
                            $seen[] = $req;
                        }
                    }
                    $new_rel = 'rel="' . implode(' ', $tokens) . '"';
                    return preg_replace('/\brel\s*=\s*(?:"[^"]*"|\'[^\']*\'|[^\s"\'=<>`]+)/i', $new_rel, $tag, 1);
                }

                return preg_replace('/^<a\b/i', '<a rel="sponsored nofollow noopener"', $tag, 1);
            },
            $content
        );
    }
}

if (function_exists('add_filter') && function_exists('tchp_filter_affiliate_links')) {
    add_filter('the_content', 'tchp_filter_affiliate_links', 20);
}

/**
 * Строгая семантическая цветовая классификация тегов ТЧП:
 * - Orange: Тепловые режимы, припои, нагрев, предупреждения о дефектах
 * - Yellow: Химия, флюсы, канифоль, заметки верстака
 * - Blue: Стандарты (ГОСТ, IPC), SMD-монтаж, геометрия жал, приборы
 */
if (!function_exists('get_semantic_tag_pill')) {
    function get_semantic_tag_pill(string $tag_key): string {
        return match(strtolower($tag_key)) {
            'materials'          => 'pill-orange', // Металлы, сплавы, нагрев
            'basics'             => 'pill-yellow', // База, флюсы, канифоль
            'smd', 'tools'       => 'pill-blue',   // SMD компоненты, приборы, точность
            'defects', 'oshibki' => 'pill-orange', // Ошибки, брак, предупреждения
            default              => 'pill-blue',
        };
    }
}

/**
 * Schema.org микроразметка для страницы рубрики (CollectionPage + ItemList + BreadcrumbList)
 */
if (!function_exists('render_rubric_schema')) {
    function render_rubric_schema(array $rubric, array $articles): string {
        $rslug = $rubric['slug'] ?? 'materialy';
        $site_root_url = function_exists('home_url') ? home_url('/') : 'https://tochka-plavleniya.ru/';
        if ($rslug === 'all') {
            $canonical_url = $site_root_url . 'category/all/';
        } elseif (function_exists('get_category_by_slug') && ($cat = get_category_by_slug($rslug))) {
            $canonical_url = get_category_link($cat->term_id);
        } else {
            $canonical_url = $site_root_url . 'category/' . urlencode($rslug) . '/';
        }
        $itemList = [];
        $pos = 1;
        foreach ($articles as $art) {
            $aslug = $art['slug'] ?? '';
            $aid = $art['id'] ?? 0;
            if (function_exists('tchp_get_article_url')) {
                $raw_art_url = tchp_get_article_url($aslug, $aid);
                $itemUrl = (str_starts_with($raw_art_url, 'http://') || str_starts_with($raw_art_url, 'https://'))
                    ? $raw_art_url
                    : ("https://tochka-plavleniya.ru" . (str_starts_with($raw_art_url, '/') ? $raw_art_url : '/' . $raw_art_url));
            } else {
                $itemUrl = "https://tochka-plavleniya.ru/" . urlencode($aslug) . "/";
            }
            $itemList[] = [
                "@type" => "ListItem",
                "position" => $pos++,
                "url" => $itemUrl,
                "name" => $art['title'] ?? ''
            ];
        }

        $itemlist_id = $canonical_url . "#itemlist";
        $schema = [
            "@context" => "https://schema.org",
            "@graph" => [
                [
                    "@type" => "CollectionPage",
                    "@id" => $canonical_url . "#webpage",
                    "url" => $canonical_url,
                    "name" => ($rubric['title'] ?? 'Рубрика') . " — Журнал ТОЧКА ПЛАВЛЕНИЯ",
                    "description" => $rubric['lead'] ?? '',
                    "inLanguage" => "ru",
                    "isPartOf" => [
                        "@type" => "WebSite",
                        "@id" => "https://tochka-plavleniya.ru/#website",
                        "url" => "https://tochka-plavleniya.ru/",
                        "name" => "ТОЧКА ПЛАВЛЕНИЯ // ТЧП"
                    ],
                    "mainEntity" => [
                        "@id" => $itemlist_id
                    ]
                ],
                [
                    "@type" => "ItemList",
                    "@id" => $itemlist_id,
                    "numberOfItems" => count($itemList),
                    "itemListElement" => $itemList
                ],
                [
                    "@type" => "BreadcrumbList",
                    "itemListElement" => [
                        [
                            "@type" => "ListItem",
                            "position" => 1,
                            "name" => "Главная",
                            "item" => "https://tochka-plavleniya.ru/"
                        ],
                        [
                            "@type" => "ListItem",
                            "position" => 2,
                            "name" => ($rslug === 'all' ? "Архив" : "Рубрики журнала"),
                            "item" => ($rslug === 'all' ? "https://tochka-plavleniya.ru/archive/" : "https://tochka-plavleniya.ru/#rubrics")
                        ],
                        [
                            "@type" => "ListItem",
                            "position" => 3,
                            "name" => $rubric['title'] ?? 'Рубрика',
                            "item" => $canonical_url
                        ]
                    ]
                ]
            ]
        ];

        return "<script type=\"application/ld+json\">\n" . json_encode($schema, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT) . "\n</script>";
    }
}

if (!function_exists('tchp_get_article_url')) {
    /**
     * Возвращает корректный URL статьи как для WordPress, так и для автономного PHP-сервера
     */
    function tchp_get_article_url(string $slug, int $id = 0): string {
        $site_root = function_exists('home_url') ? home_url('/') : '/';
        if (function_exists('get_permalink') && $id > 0 && function_exists('get_post') && get_post($id)) {
            return get_permalink($id);
        }
        if (function_exists('home_url') && function_exists('get_posts')) {
            return home_url('/' . urlencode($slug) . '/');
        }
        if (PHP_SAPI === 'cli-server') {
            return $site_root . urlencode($slug) . '/';
        }
        return $site_root . 'article.php?slug=' . urlencode($slug);
    }
}

if (!function_exists('tp_icon')) {
    /**
     * Возвращает локальную Lucide SVG-иконку из assets/icons/
     */
    function tp_icon(string $name, string $class = ''): string {
        static $cache = [];
        $clean_name = preg_replace('/[^a-zA-Z0-9_-]/', '', $name);
        
        if (!isset($cache[$clean_name])) {
            $path = __DIR__ . '/../assets/icons/' . $clean_name . '.svg';
            if (file_exists($path)) {
                $cache[$clean_name] = file_get_contents($path);
            } else {
                $cache[$clean_name] = '';
            }
        }
        
        if (empty($cache[$clean_name])) {
            return '';
        }
        
        $svg = $cache[$clean_name];
        $classes = trim('tp-icon ' . $class);
        if (!empty($classes)) {
            $svg = preg_replace('/^<svg\b/', '<svg class="' . esc_attr($classes) . '"', $svg, 1);
        }
        return $svg;
    }
}

// ─────────────────────────────────────────────────────────────────────────────
// ЕДИНЫЙ ИСТОЧНИК ПРАВДЫ: РЕЕСТР МАТЕРИАЛОВ ТЧП
// ─────────────────────────────────────────────────────────────────────────────
require_once dirname(__DIR__) . '/data/materials-registry.php';

if (!function_exists('tchp_get_materials_registry')) {
    function tchp_get_materials_registry(): array {
        global $MATERIALS_REGISTRY;
        return $MATERIALS_REGISTRY ?? [];
    }
}

if (!function_exists('tchp_get_express_workbench_matrix')) {
    /**
     * Формирует единую матрицу уставок экспресс-калькулятора (index.php)
     * строго на базе $MATERIALS_REGISTRY без дублирования в клиентском JS.
     */
    function tchp_get_express_workbench_matrix(): array {
        global $MATERIALS_REGISTRY;
        $solders = $MATERIALS_REGISTRY['solders'] ?? [];
        $matrix = [];

        // Калиброванные пресеты, строго согласованные с SSOT theme4/data/materials-registry.php (без дельта-арифметики)
        $known_presets = [
            'pos61' => [
                'smd'    => ['range' => '260 – 295', 'liq' => '183–190 °C', 'delta' => 'по реестру материалов (SSOT)', 'max' => 295],
                'pth'    => ['range' => '270 – 315', 'liq' => '183–190 °C', 'delta' => 'по реестру материалов (SSOT)', 'max' => 315],
                'copper' => ['range' => '290 – 320', 'liq' => '183–190 °C', 'delta' => 'по реестру материалов (широкое жало)', 'max' => 320],
            ],
            'sn63pb37' => [
                'smd'    => ['range' => '250 – 285', 'liq' => '183 °C', 'delta' => 'по реестру материалов (эвтектика)', 'max' => 285],
                'pth'    => ['range' => '270 – 305', 'liq' => '183 °C', 'delta' => 'по реестру материалов (эвтектика)', 'max' => 305],
                'copper' => ['range' => '290 – 315', 'liq' => '183 °C', 'delta' => 'по реестру материалов (широкое жало)', 'max' => 315],
            ],
            'pos40' => [
                'smd'    => ['range' => '280 – 310', 'liq' => '183–238 °C', 'delta' => 'по реестру материалов (SSOT)', 'max' => 310],
                'pth'    => ['range' => '300 – 330', 'liq' => '183–238 °C', 'delta' => 'по реестру материалов (SSOT)', 'max' => 330],
                'copper' => ['range' => '315 – 340', 'liq' => '183–238 °C', 'delta' => 'по реестру материалов (широкое жало)', 'max' => 340],
            ],
            'sac305' => [
                'smd'    => ['range' => '310 – 325', 'liq' => '217–220 °C', 'delta' => 'по реестру материалов (SSOT)', 'max' => 325],
                'pth'    => ['range' => '310 – 335', 'liq' => '217–220 °C', 'delta' => 'по реестру материалов (SSOT)', 'max' => 335],
                'copper' => ['range' => '320 – 340', 'liq' => '217–220 °C', 'delta' => 'по реестру материалов (с нижним подогревом)', 'max' => 340],
            ],
            'sn42bi58' => [
                'smd'    => ['range' => '160 – 185', 'liq' => '138 °C', 'delta' => 'по реестру материалов (SSOT)', 'max' => 185],
                'pth'    => ['range' => '165 – 195', 'liq' => '138 °C', 'delta' => 'по реестру материалов (SSOT)', 'max' => 195],
                'copper' => ['range' => '175 – 200', 'liq' => '138 °C', 'delta' => 'по реестру материалов (макс. 200 °C)', 'max' => 200],
            ],
            'sac405' => [
                'smd'    => ['range' => '300 – 330', 'liq' => '217–220 °C', 'delta' => 'по реестру материалов (SSOT)', 'max' => 330],
                'pth'    => ['range' => '315 – 340', 'liq' => '217–220 °C', 'delta' => 'по реестру материалов (SSOT)', 'max' => 340],
                'copper' => ['range' => '325 – 345', 'liq' => '217–220 °C', 'delta' => 'по реестру материалов (с нижним подогревом)', 'max' => 345],
            ],
            'snbiago' => [
                'smd'    => ['range' => '165 – 185', 'liq' => '137–140 °C', 'delta' => 'по реестру материалов (SSOT)', 'max' => 185],
                'pth'    => ['range' => '170 – 195', 'liq' => '137–140 °C', 'delta' => 'по реестру материалов (SSOT)', 'max' => 195],
                'copper' => ['range' => '180 – 205', 'liq' => '137–140 °C', 'delta' => 'по реестру материалов (макс. 205 °C)', 'max' => 205],
            ],
            'roze' => [
                'smd'    => ['range' => '120 – 135', 'liq' => '94–96 °C', 'delta' => 'только демонтаж (SSOT)', 'max' => 135],
                'pth'    => ['range' => '125 – 145', 'liq' => '94–96 °C', 'delta' => 'только демонтаж (SSOT)', 'max' => 145],
                'copper' => ['range' => '130 – 150', 'liq' => '94–96 °C', 'delta' => 'только демонтаж (SSOT)', 'max' => 150],
            ],
            'vuda' => [
                'smd'    => ['range' => '85 – 100', 'liq' => '68–72 °C', 'delta' => 'только демонтаж, Cd токсичен (SSOT)', 'max' => 100],
                'pth'    => ['range' => '90 – 105', 'liq' => '68–72 °C', 'delta' => 'только демонтаж, Cd токсичен (SSOT)', 'max' => 105],
                'copper' => ['range' => '95 – 110', 'liq' => '68–72 °C', 'delta' => 'только демонтаж, Cd токсичен (SSOT)', 'max' => 110],
            ],
            'wood' => [
                'smd'    => ['range' => '85 – 100', 'liq' => '68–72 °C', 'delta' => 'только демонтаж, Cd токсичен (SSOT)', 'max' => 100],
                'pth'    => ['range' => '90 – 105', 'liq' => '68–72 °C', 'delta' => 'только демонтаж, Cd токсичен (SSOT)', 'max' => 105],
                'copper' => ['range' => '95 – 110', 'liq' => '68–72 °C', 'delta' => 'только демонтаж, Cd токсичен (SSOT)', 'max' => 110],
            ],
        ];

        foreach ($solders as $id => $s) {
            if (isset($known_presets[$id])) {
                $matrix[$id] = $known_presets[$id];
                continue;
            }
            $t_min = $s['t_melt_min'] ?? 183;
            $t_max = $s['t_melt_max'] ?? 190;
            $w_min = $s['t_work_min'] ?? ($t_max + 50);
            $w_max = $s['t_work_max'] ?? ($t_max + 100);
            $liq_str = ($t_min === $t_max) ? "{$t_max} °C" : "{$t_min}–{$t_max} °C";

            $matrix[$id] = [
                'smd'    => ['range' => "{$w_min} – " . min($w_max, $w_min + 35), 'liq' => $liq_str, 'delta' => 'по реестру материалов', 'max' => min($w_max, $w_min + 35)],
                'pth'    => ['range' => ($w_min + 15) . " – {$w_max}", 'liq' => $liq_str, 'delta' => 'по реестру материалов', 'max' => $w_max],
                'copper' => ['range' => ($w_min + 30) . " – " . ($w_max + 20), 'liq' => $liq_str, 'delta' => 'массивные полигоны', 'max' => $w_max + 20],
            ];
        }

        return $matrix;
    }
}

if (!function_exists('tchp_process_article_anchors')) {
    /**
     * Обработка якорей и TOC в HTML статьи с обеспечением 100% документной уникальности всех ID.
     * 
     * 1. Резервирует системные ID шаблона (main-content, reading-progress, sec-tools, etc.).
     * 2. Обнаруживает и устраняет дубликаты ID среди любых тегов (<div id="step-one">, <section id="step-one">),
     *    присваивая суффиксы -2, -3.
     * 3. Обрабатывает заголовки <h2>, формирует $article_toc,
     *    устраняет коллизии с уже занятыми ID.
     * 
     * @param string $content_html Исходный HTML контента статьи
     * @param array  &$article_toc Массив TOC: [['id' => '...', 'title' => '...'], ...]
     * @param array  &$detected_duplicates Массив обнаруженных дубликатов non-H2 ID
     * @return string Итоговый HTML со 100% уникальными ID
     */
    function tchp_process_article_anchors(string $content_html, array &$article_toc = [], array &$detected_duplicates = []): string {
        $article_toc = [];
        $detected_duplicates = [];
        
        // Системные зарезервированные ID интерфейса
        $reserved_ids = [
            'main-content'          => true,
            'article-faq'           => true,
            'reading-progress'      => true,
            'reading-progress-bar'  => true,
            'btnWorkbenchMode'      => true,
            'copy-article-link-btn' => true,
            'mobile-menu'           => true,
            'theme-toggle'          => true,
            'table-of-contents'     => true,
            'sec-tools'             => true,
            'sec-faq'               => true,
            'sec-sources'           => true,
            'sec-calc'              => true,
            'search-modal'          => true,
            'lab-drawer-backdrop'   => true,
            'cookie-consent-banner' => true,
            'scroll-to-menu-btn'    => true,
        ];
        
        $used_ids = $reserved_ids;

        // ЭТАП 1: Обработка всех элементов кроме <h2> (div, section, p, etc.)
        // Если у двух не-H2 элементов одинаковый ID, второму присваиваем -2, -3...
        // чтобы гарантировать отсутствие дублей ID в документе.
        $content_html = preg_replace_callback('/<([a-z0-9]+)\b([^>]*\bid=(["\'])([^"\']+)\3[^>]*)>/i', function($matches) use (&$used_ids, &$detected_duplicates) {
            $tag = strtolower($matches[1]);
            $attrs = $matches[2];
            $id = $matches[4];

            if ($tag === 'h2') {
                return $matches[0]; // H2 обрабатываются на Этапе 2
            }

            if (!isset($used_ids[$id])) {
                $used_ids[$id] = true;
                return $matches[0];
            }

            // Коллизия обнаружена среди не-H2 тегов или с системным ID
            $detected_duplicates[] = $id;
            $counter = 2;
            $new_id = $id . '-' . $counter;
            while (isset($used_ids[$new_id])) {
                $counter++;
                $new_id = $id . '-' . $counter;
            }
            $used_ids[$new_id] = true;

            $esc_fn = function_exists('esc_attr') ? 'esc_attr' : 'htmlspecialchars';
            $new_attrs = preg_replace('/\bid=(["\'])' . preg_quote($id, '/') . '\1/i', 'id="' . $esc_fn($new_id) . '"', $attrs, 1);
            return '<' . $matches[1] . $new_attrs . '>';
        }, $content_html);

        // ЭТАП 2: Последовательная обработка <h2> заголовков
        $content_html = preg_replace_callback('/<h2([^>]*)>(.*?)<\/h2>/i', function($matches) use (&$article_toc, &$used_ids) {
            $attrs = $matches[1];
            $heading_content = $matches[2];
            $heading_title = trim(strip_tags($heading_content));
            $esc_fn = function_exists('esc_attr') ? 'esc_attr' : 'htmlspecialchars';

            // Вариант А: ID уже был задан в атрибутах
            if (preg_match('/\bid=(["\'])([^"\']+)\1/i', $attrs, $id_match)) {
                $existing_id = $id_match[2];
                if (!isset($used_ids[$existing_id])) {
                    $used_ids[$existing_id] = true;
                    $article_toc[] = [
                        'id'    => $existing_id,
                        'title' => $heading_title,
                    ];
                    return $matches[0];
                }

                // Коллизия: добавляем инкрементный суффикс
                $counter = 2;
                $candidate = $existing_id . '-' . $counter;
                while (isset($used_ids[$candidate])) {
                    $counter++;
                    $candidate = $existing_id . '-' . $counter;
                }
                $used_ids[$candidate] = true;
                $article_toc[] = [
                    'id'    => $candidate,
                    'title' => $heading_title,
                ];
                $new_attrs = preg_replace('/\bid=(["\'])' . preg_quote($existing_id, '/') . '\1/i', 'id="' . $esc_fn($candidate) . '"', $attrs, 1);
                return '<h2' . $new_attrs . '>' . $heading_content . '</h2>';
            }

            // Вариант Б: ID отсутствует -> генерируем slug из заголовка
            $slug_fn = function_exists('sanitize_title') ? 'sanitize_title' : function($str) {
                return strtolower(trim(preg_replace('/[^a-z0-9]+/i', '-', (string)$str), '-'));
            };
            $heading_slug = $slug_fn($heading_title);
            if (empty($heading_slug)) {
                $heading_slug = 'section';
            }
            $candidate = $heading_slug;
            $counter = 2;
            while (isset($used_ids[$candidate])) {
                $candidate = $heading_slug . '-' . $counter;
                $counter++;
            }
            $used_ids[$candidate] = true;
            $article_toc[] = [
                'id'    => $candidate,
                'title' => $heading_title,
            ];
            return '<h2 id="' . $esc_fn($candidate) . '"' . $attrs . '>' . $heading_content . '</h2>';
        }, $content_html);

        return $content_html;
    }
}

/**
 * GEO: машиночитаемые факты статьи из метаполей плагина tchp-content.
 * Возвращает PropertyValue (припой, температуры, стандарт), citation (источники)
 * и reviewedBy (редакционная проверка ОТК) для JSON-LD.
 */
if (!function_exists('tchp_get_geo_facts')) {
    function tchp_get_geo_facts($post_id) {
        $post_id = (int) $post_id;
        $empty = ['additionalProperty' => [], 'citation' => [], 'reviewedBy' => null, 'keywords' => []];
        if ($post_id <= 0 || !function_exists('get_post_meta')) {
            return $empty;
        }
        $props = [];
        $add = static function ($name, $value) use (&$props) {
            $value = is_scalar($value) ? trim((string) $value) : '';
            if ($value !== '') {
                $props[] = ['@type' => 'PropertyValue', 'name' => $name, 'value' => $value];
            }
        };
        // Припой и температуры — только если применимы к теме статьи.
        // 'universal' в метаполе означает «обзор/не про конкретный сплав».
        $alloy = trim((string) get_post_meta($post_id, 'tchp_solder_alloy', true));
        if ($alloy !== '' && $alloy !== 'universal') {
            $add('Припой (канонический ID)', $alloy);
        }
        $temp_range = trim((string) get_post_meta($post_id, 'tchp_temp_range', true));
        $temp_peak  = trim((string) get_post_meta($post_id, 'tchp_temp_peak', true));
        if ($temp_range !== '' || $temp_peak !== '') {
            $add('Тип температуры', get_post_meta($post_id, 'tchp_temp_kind', true));
            $add('Температурный диапазон, °C', $temp_range);
            $add('Пиковая температура, °C', $temp_peak);
        }
        $add('Стандарт', get_post_meta($post_id, 'tchp_standard', true));
        $add('Класс стандарта', get_post_meta($post_id, 'tchp_standard_class', true));
        $add('Пояснение к стандарту', get_post_meta($post_id, 'tchp_standard_description', true));

        $citations = [];
        if (function_exists('tchp_get_article_sources')) {
            foreach ((array) tchp_get_article_sources($post_id) as $src) {
                if (empty($src['title'])) {
                    continue;
                }
                $c = ['@type' => 'CreativeWork', 'name' => $src['title']];
                if (!empty($src['url'])) {
                    $c['url'] = $src['url'];
                }
                if (!empty($src['standard'])) {
                    $c['identifier'] = $src['standard'];
                }
                $citations[] = $c;
            }
        }

        $reviewed_by = null;
        if (function_exists('tchp_get_editorial_data')) {
            $ed = tchp_get_editorial_data($post_id);
            if (!empty($ed['is_verified']) && !empty($ed['reviewer_name'])) {
                $reviewed_by = ['@type' => 'Person', 'name' => $ed['reviewer_name']];
                if (!empty($ed['reviewed_at'])) {
                    $reviewed_by['dateModified'] = $ed['reviewed_at'];
                }
            }
        }

        $keywords = [];
        $alloy = trim((string) get_post_meta($post_id, 'tchp_solder_alloy', true));
        if ($alloy !== '' && $alloy !== 'universal') {
            $keywords[] = $alloy;
        }
        $standard = trim((string) get_post_meta($post_id, 'tchp_standard', true));
        if ($standard !== '') {
            $keywords[] = $standard;
        }
        if (function_exists('get_the_tags')) {
            foreach ((array) get_the_tags($post_id) as $tag) {
                if (!empty($tag->name)) {
                    $keywords[] = $tag->name;
                }
            }
        }
        if (function_exists('get_the_category')) {
            foreach ((array) get_the_category($post_id) as $cat) {
                if (!empty($cat->name)) {
                    $keywords[] = $cat->name;
                }
            }
        }

        return [
            'additionalProperty' => $props,
            'citation'           => $citations,
            'reviewedBy'         => $reviewed_by,
            'keywords'           => array_values(array_unique($keywords)),
        ];
    }
}

/**
 * GEO: полный JSON-LD статьи для WordPress (TechArticle + Breadcrumb + FAQPage).
 * Используется в single.php, когда разметкой владеет тема, а не Rank Math.
 */
if (!function_exists('tchp_render_wp_article_schema')) {
    function tchp_render_wp_article_schema($post_id) {
        $post_id = (int) $post_id;
        if ($post_id <= 0 || !function_exists('get_permalink')) {
            return '';
        }
        $permalink  = get_permalink($post_id);
        $title      = get_the_title($post_id);
        $excerpt    = function_exists('get_the_excerpt') ? (string) get_the_excerpt($post_id) : '';
        $desc       = trim(wp_strip_all_tags($excerpt));
        if ($desc === '') {
            $desc = wp_trim_words(wp_strip_all_tags((string) get_post_field('post_content', $post_id)), 30, '…');
        }
        $author_id  = (int) get_post_field('post_author', $post_id);
        $author     = $author_id && function_exists('get_the_author_meta') ? (string) get_the_author_meta('display_name', $author_id) : '';
        $site_name  = function_exists('get_bloginfo') ? (string) get_bloginfo('name') : 'ТОЧКА ПЛАВЛЕНИЯ';
        $home       = function_exists('home_url') ? home_url('/') : '/';
        $logo       = function_exists('get_template_directory_uri') ? get_template_directory_uri() . '/assets/img/og-cover.png' : '';
        $facts      = tchp_get_geo_facts($post_id);
        $content    = (string) get_post_field('post_content', $post_id);
        $words      = preg_split('/\s+/u', trim(wp_strip_all_tags($content)), -1, PREG_SPLIT_NO_EMPTY);

        $article = [
            '@type'              => 'TechArticle',
            '@id'                => $permalink . '#article',
            'headline'           => $title,
            'description'        => $desc,
            'inLanguage'         => 'ru-RU',
            'url'                => $permalink,
            'mainEntityOfPage'   => $permalink,
            'datePublished'      => get_the_date('c', $post_id),
            'dateModified'       => get_the_modified_date('c', $post_id),
            'isAccessibleForFree'=> true,
            'wordCount'          => is_array($words) ? count($words) : 0,
            'author'             => [
                '@type' => 'Person',
                'name'  => $author !== '' ? $author : $site_name,
            ],
            'publisher'          => [
                '@type' => 'Organization',
                'name'  => $site_name,
                'url'   => $home,
            ],
        ];
        if ($logo !== '') {
            $article['publisher']['logo'] = ['@type' => 'ImageObject', 'url' => $logo];
        }
        $difficulty = trim((string) get_post_meta($post_id, 'tchp_difficulty', true));
        if ($difficulty !== '') {
            $article['proficiencyLevel'] = $difficulty;
        }
        if (!empty($facts['additionalProperty'])) {
            $article['additionalProperty'] = $facts['additionalProperty'];
        }
        if (!empty($facts['citation'])) {
            $article['citation'] = $facts['citation'];
        }
        if (!empty($facts['reviewedBy'])) {
            $article['reviewedBy'] = $facts['reviewedBy'];
        }
        if (!empty($facts['keywords'])) {
            $article['keywords'] = implode(', ', $facts['keywords']);
        }
        $cats = function_exists('get_the_category') ? (array) get_the_category($post_id) : [];
        if (!empty($cats)) {
            $cat_names = [];
            foreach ($cats as $cat) {
                if (!empty($cat->name)) {
                    $cat_names[] = $cat->name;
                }
            }
            if ($cat_names) {
                $article['articleSection'] = implode(', ', $cat_names);
            }
        }

        $graph = [$article];

        $items = [['@type' => 'ListItem', 'position' => 1, 'name' => 'Главная', 'item' => $home]];
        if (!empty($cats[0])) {
            $items[] = [
                '@type'    => 'ListItem',
                'position' => 2,
                'name'     => $cats[0]->name,
                'item'     => get_category_link($cats[0]->term_id),
            ];
        }
        $items[] = [
            '@type'    => 'ListItem',
            'position' => count($items) + 1,
            'name'     => $title,
            'item'     => $permalink,
        ];
        $graph[] = ['@type' => 'BreadcrumbList', 'itemListElement' => $items];

        if (function_exists('tchp_get_article_faq')) {
            $faq = tchp_get_article_faq($post_id);
            if (!empty($faq)) {
                $questions = [];
                foreach ((array) $faq as $item) {
                    if (!empty($item['q']) && !empty($item['a'])) {
                        $questions[] = [
                            '@type'          => 'Question',
                            'name'           => $item['q'],
                            'acceptedAnswer' => ['@type' => 'Answer', 'text' => $item['a']],
                        ];
                    }
                }
                if ($questions) {
                    $graph[] = ['@type' => 'FAQPage', '@id' => $permalink . '#faq', 'mainEntity' => $questions];
                }
            }
        }

        return "<script type=\"application/ld+json\">\n"
            . json_encode(['@context' => 'https://schema.org', '@graph' => $graph], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT)
            . "\n</script>";
    }
}

if (!function_exists('tchp_classify_preview_image')) {
    /**
     * Классифицирует превью статьи:
     * - mascot (прозрачная Снюся): можно выводить без рамки; вылет за контур допускается умеренно.
     * - schematic (SVG-чертёж / схема): непрозрачное изображение, ВСЕГДА строго внутри чертёжной рамки.
     * - photo (растровое фото / обложка): проверяет альфа-канал по углам (если файл локальный и доступен GD),
     *   непрозрачные всегда строго внутри рамки карточки.
     */
    function tchp_classify_preview_image(string $img_url): array {
        $url_l = strtolower($img_url);
        $path_only = (string) (parse_url($url_l, PHP_URL_PATH) ?? $url_l);

        if (strpos($path_only, '/assets/img/mascot/') !== false) {
            return ['kind' => 'mascot', 'is_transparent' => true, 'allow_breakout' => true];
        }

        if (strpos($path_only, '/schematics/') !== false || substr($path_only, -4) === '.svg') {
            return ['kind' => 'schematic', 'is_transparent' => false, 'allow_breakout' => false];
        }

        // Проверка реальной прозрачности по 4 углам для локальных PNG/WebP при наличии GD
        $ext = strtolower(pathinfo($path_only, PATHINFO_EXTENSION));
        if (in_array($ext, ['png', 'webp'], true) && strpos($path_only, '/assets/') === 0) {
            $local_file = dirname(__DIR__) . str_replace('/', DIRECTORY_SEPARATOR, $path_only);
            if (is_file($local_file) && function_exists('imagecreatefrompng')) {
                $im = null;
                if ($ext === 'png') {
                    $im = @imagecreatefrompng($local_file);
                } elseif ($ext === 'webp' && function_exists('imagecreatefromwebp')) {
                    $im = @imagecreatefromwebp($local_file);
                }
                if ($im) {
                    $w = imagesx($im);
                    $h = imagesy($im);
                    $transparent_corners = 0;
                    $corners = [[0, 0], [max(0, $w - 1), 0], [0, max(0, $h - 1)], [max(0, $w - 1), max(0, $h - 1)]];
                    foreach ($corners as [$cx, $cy]) {
                        $rgba = imagecolorat($im, $cx, $cy);
                        $alpha = ($rgba >> 24) & 0x7F; // 0 = opaque, 127 = fully transparent
                        if ($alpha >= 100) {
                            $transparent_corners++;
                        }
                    }
                    imagedestroy($im);
                    if ($transparent_corners >= 3) {
                        return ['kind' => 'mascot', 'is_transparent' => true, 'allow_breakout' => true];
                    }
                }
            }
        }

        return ['kind' => 'photo', 'is_transparent' => false, 'allow_breakout' => false];
    }
}

if (!function_exists('tchp_assign_bento_breakouts')) {
    /**
     * Правило вкуса и умеренности для сетки превью:
     * выходить за контур могут ТОЛЬКО прозрачные Снюси, не более $max_breakouts на экран (по умолчанию 2)
     * и никогда не в двух соседних карточках подряд.
     */
    function tchp_assign_bento_breakouts(array $items, int $max_breakouts = 2): array {
        $count = 0;
        $prev_breakout = false;
        foreach ($items as $idx => &$item) {
            $can = !empty($item['allow_breakout']) && (($item['img_kind'] ?? '') === 'mascot');
            if ($can && $count < $max_breakouts && !$prev_breakout) {
                $item['breakout'] = true;
                $count++;
                $prev_breakout = true;
            } else {
                $item['breakout'] = false;
                $prev_breakout = false;
            }
        }
        unset($item);
        return $items;
    }
}

if (!function_exists('tchp_get_articles_url')) {
    /**
     * Канонический URL отдельного каталога всех статей и уроков.
     */
    function tchp_get_articles_url(): string {
        if (function_exists('home_url')) {
            return home_url('/articles/');
        }
        return '/articles/';
    }
}

if (!function_exists('tchp_collect_bento_articles')) {
    /**
     * Единая сборка карточек для каталога /articles/ и компактного превью на главной.
     */
    function tchp_collect_bento_articles(array $static_articles, string $assets_base, int $wp_limit = 50): array {
        $items = [];
        $seen = [];

        if (function_exists('get_posts')) {
            $wp_posts = get_posts([
                'numberposts' => $wp_limit,
                'post_status' => 'publish',
                'post_type'   => 'post',
                'orderby'     => 'date',
                'order'       => 'DESC',
            ]);
            foreach ($wp_posts as $p) {
                $slug = $p->post_name ?? '';
                if (!$slug || isset($seen[$slug])) continue;
                $seen[$slug] = true;

                $cats = get_the_category($p->ID);
                $primary_cat = !empty($cats) ? $cats[0]->name : 'Инженерия';
                $cat_slug = !empty($cats) ? $cats[0]->slug : 'materials';
                $content_text = strip_tags($p->post_content);
                $char_count = function_exists('mb_strlen') ? mb_strlen($content_text, 'UTF-8') : strlen($content_text);
                $read_min = max(2, min(15, (int)round($char_count / 1100)));
                $excerpt = !empty($p->post_excerpt)
                    ? $p->post_excerpt
                    : (function_exists('wp_trim_words') ? wp_trim_words($content_text, 22, '...') : mb_substr($content_text, 0, 140) . '...');
                $img = (function_exists('get_the_post_thumbnail_url') ? get_the_post_thumbnail_url($p->ID, 'large') : '') ?: ($assets_base . '/assets/img/og-cover.png');
                $meta = tchp_classify_preview_image($img);

                $items[] = [
                    'id'             => $p->ID,
                    'slug'           => $slug,
                    'title'          => get_the_title($p->ID),
                    'tag'            => $cat_slug,
                    'badge'          => '[' . safe_strtoupper($primary_cat) . ']',
                    'time'           => $read_min . ' мин',
                    'read_min'       => $read_min,
                    'img'            => $img,
                    'img_kind'       => $meta['kind'],
                    'allow_breakout' => $meta['allow_breakout'],
                    'gif'            => '',
                    'excerpt'        => $excerpt,
                    'href'           => get_permalink($p->ID),
                    'is_wp'          => true,
                ];
            }
        }

        $mascot_cycle = ['1', '4', '2', '3'];
        $m_idx = 0;
        foreach ($static_articles as $sa) {
            if (!empty($sa['draft'])) continue;
            $sslug = $sa['slug'] ?? '';
            if (!$sslug || isset($seen[$sslug])) continue;
            $seen[$sslug] = true;

            $raw_img = $sa['image'] ?? '';
            $gif_img = '';
            if (empty($raw_img)) {
                $m_num = $mascot_cycle[$m_idx % count($mascot_cycle)];
                $m_idx++;
                $raw_img = $assets_base . '/assets/img/mascot/' . $m_num . '.webp';
                $gif_img = $assets_base . '/assets/img/mascot/' . $m_num . '-anim.webp';
            } else {
                if (str_starts_with($raw_img, '/') && !empty($assets_base)) {
                    $raw_img = rtrim($assets_base, '/') . $raw_img;
                }
                if (preg_match('#/assets/img/mascot/([1-4])\.webp$#', $raw_img, $mm)) {
                    $gif_img = $assets_base . '/assets/img/mascot/' . $mm[1] . '-anim.webp';
                }
            }
            $meta = tchp_classify_preview_image($raw_img);
            $rmin = (int)($sa['read_min'] ?? 3);

            $items[] = [
                'id'             => $sa['id'] ?? 0,
                'slug'           => $sslug,
                'title'          => $sa['title'] ?? '',
                'tag'            => $sa['tag_key'] ?? 'basics',
                'badge'          => '[' . safe_strtoupper($sa['tag'] ?? 'Регламент') . ']',
                'time'           => $rmin . ' мин',
                'read_min'       => $rmin,
                'img'            => $raw_img,
                'img_kind'       => $meta['kind'],
                'allow_breakout' => $meta['allow_breakout'],
                'gif'            => $gif_img,
                'excerpt'        => $sa['excerpt'] ?? '',
                'href'           => tchp_get_article_url($sslug, $sa['id'] ?? 0),
                'is_wp'          => false,
            ];
        }

        return tchp_assign_bento_breakouts($items, 2);
    }
}


