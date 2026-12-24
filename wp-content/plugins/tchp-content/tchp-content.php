<?php
/**
 * Plugin Name: ТЧП Контент и Регламент (TCHP Content Core)
 * Plugin URI: https://tochka-plavleniya.ru/
 * Description: Регистрация инженерных метаполей, строгая REST-валидация, защита прав на редакционную проверку, вычисление отпечатка контента и интерфейс редактора.
 * Version: 1.1.2
 * Author: Лаборатория «ТОЧКА ПЛАВЛЕНИЯ»
 * License: GPL-2.0+
 */

defined('ABSPATH') || exit;

define('TCHP_CONTENT_VERSION', '1.1.2');

/**
 * 1. Роли и права (Capabilities)
 */
function tchp_register_capabilities() {
    $roles = ['administrator', 'editor'];
    foreach ($roles as $role_slug) {
        $role = get_role($role_slug);
        if ($role && !$role->has_cap('tchp_review_content')) {
            $role->add_cap('tchp_review_content');
        }
    }
}
if (function_exists('register_activation_hook')) {
    register_activation_hook(__FILE__, 'tchp_register_capabilities');
}
add_action('admin_init', 'tchp_register_capabilities');

/**
 * Проверка прав пользователя на редакционную проверку конкретной записи
 */
function tchp_can_user_review_post($user_id, $post_id) {
    if (!user_can($user_id, 'tchp_review_content')) {
        return false;
    }
    return user_can($user_id, 'edit_post', $post_id);
}

/**
 * 2. Канонический реестр припоев и нормализатор алиасов
 */
function tchp_get_canonical_alloys() {
    return [
        'pos61',
        'sn63pb37',
        'pos40',
        'sac305',
        'sac405',
        'sn42bi58',
        'snbiago',
        'roze',
        'vuda',
        'universal',
    ];
}

/**
 * Нормализация идентификатора сплава (алиасы -> канонические ID)
 * wood -> vuda, rose -> roze.
 * universal — обзорный материал / регламент, а не физический сплав.
 */
function tchp_normalize_solder_alloy($alloy) {
    if (!is_string($alloy)) {
        return '';
    }
    $alloy = sanitize_key(trim($alloy));
    if ($alloy === 'wood') {
        $alloy = 'vuda';
    } elseif ($alloy === 'rose') {
        $alloy = 'roze';
    }
    $canonical = tchp_get_canonical_alloys();
    if (in_array($alloy, $canonical, true)) {
        return $alloy;
    }
    return '';
}

/**
 * Предварительная нормализация REST-запросов до валидации схемы
 */
add_filter('rest_pre_dispatch', function ($result, $server, $request) {
    if ($request instanceof WP_REST_Request) {
        $meta = $request->get_param('meta');
        if (is_array($meta) && isset($meta['tchp_solder_alloy'])) {
            $raw_alloy = (string) $meta['tchp_solder_alloy'];
            $normalized = tchp_normalize_solder_alloy($raw_alloy);
            if (!empty($normalized)) {
                $meta['tchp_solder_alloy'] = $normalized;
                $request->set_param('meta', $meta);
            }
        }
    }
    return $result;
}, 10, 3);

/**
 * Валидация метаполей перед записью в базу через REST API
 * Защищает от молчаливой очистки существующих данных и отклоняет пустые/невалидные значения с кодом 400.
 */
add_filter('rest_pre_insert_post', function ($prepared_post, $request) {
    $meta = $request->get_param('meta');
    if (!is_array($meta)) {
        return $prepared_post;
    }

    // 1. Проверка FAQ: если поле передано, валидируем каждый элемент
    if (array_key_exists('tchp_faq_items', $meta)) {
        if (!is_array($meta['tchp_faq_items'])) {
            return new WP_Error('rest_invalid_param', 'Поле meta.tchp_faq_items должно быть массивом.', ['status' => 400]);
        }
        foreach ($meta['tchp_faq_items'] as $idx => $item) {
            if (!is_array($item)) {
                return new WP_Error('rest_invalid_param', sprintf('Элемент meta.tchp_faq_items[%d] должен быть объектом.', $idx), ['status' => 400]);
            }
            $stripped_q = function_exists('wp_strip_all_tags') ? wp_strip_all_tags($item['q']) : strip_tags($item['q']);
            if (!isset($item['q']) || !is_string($item['q']) || trim($stripped_q) === '') {
                return new WP_Error('rest_invalid_param', sprintf('Вопрос в meta.tchp_faq_items[%d].q не может быть пустым (в том числе после очистки HTML).', $idx), ['status' => 400]);
            }
            $stripped_a = function_exists('wp_strip_all_tags') ? wp_strip_all_tags($item['a']) : strip_tags($item['a']);
            if (!isset($item['a']) || !is_string($item['a']) || trim($stripped_a) === '') {
                return new WP_Error('rest_invalid_param', sprintf('Ответ в meta.tchp_faq_items[%d].a не может быть пустым (в том числе после очистки HTML).', $idx), ['status' => 400]);
            }
        }
    }

    // 2. Проверка Инструментов
    if (array_key_exists('tchp_tools', $meta)) {
        if (!is_array($meta['tchp_tools'])) {
            return new WP_Error('rest_invalid_param', 'Поле meta.tchp_tools должно быть массивом.', ['status' => 400]);
        }
        foreach ($meta['tchp_tools'] as $idx => $item) {
            if (!is_array($item)) {
                return new WP_Error('rest_invalid_param', sprintf('Элемент meta.tchp_tools[%d] должен быть объектом.', $idx), ['status' => 400]);
            }
            $stripped_name = function_exists('wp_strip_all_tags') ? wp_strip_all_tags($item['name']) : strip_tags($item['name']);
            if (!isset($item['name']) || !is_string($item['name']) || trim($stripped_name) === '') {
                return new WP_Error('rest_invalid_param', sprintf('Название инструмента в meta.tchp_tools[%d].name не может быть пустым (в том числе после очистки HTML).', $idx), ['status' => 400]);
            }
        }
    }

    // 3. Проверка Источников
    if (array_key_exists('tchp_sources', $meta)) {
        if (!is_array($meta['tchp_sources'])) {
            return new WP_Error('rest_invalid_param', 'Поле meta.tchp_sources должно быть массивом.', ['status' => 400]);
        }
        foreach ($meta['tchp_sources'] as $idx => $item) {
            if (!is_array($item)) {
                return new WP_Error('rest_invalid_param', sprintf('Элемент meta.tchp_sources[%d] должен быть объектом.', $idx), ['status' => 400]);
            }
            $stripped_title = function_exists('wp_strip_all_tags') ? wp_strip_all_tags($item['title']) : strip_tags($item['title']);
            if (!isset($item['title']) || !is_string($item['title']) || trim($stripped_title) === '') {
                return new WP_Error('rest_invalid_param', sprintf('Название источника в meta.tchp_sources[%d].title не может быть пустым (в том числе после очистки HTML).', $idx), ['status' => 400]);
            }
        }
    }

    // 4. Проверка припоя (неизвестный припой -> отказ 400)
    if (array_key_exists('tchp_solder_alloy', $meta)) {
        $raw_alloy = (string) $meta['tchp_solder_alloy'];
        $norm_alloy = tchp_normalize_solder_alloy($raw_alloy);
        if (empty($norm_alloy)) {
            $allowed = tchp_get_canonical_alloys();
            return new WP_Error(
                'rest_invalid_param',
                sprintf('Недопустимый припой "%s". Разрешенные канонические: %s', esc_html($raw_alloy), implode(', ', $allowed)),
                ['status' => 400]
            );
        }
    }

    return $prepared_post;
}, 10, 2);

/**
 * 3. Регистрация мета-полей для REST API и системы
 */
add_action('init', function () {
    // Авторизация стандартных полей статьи (авторы / редакторы с edit_post)
    $auth_edit_post = function ($allowed, $meta_key, $post_id, $user_id) {
        return user_can($user_id, 'edit_post', $post_id);
    };

    // Защищенные серверные поля (запрет прямого изменения через REST meta)
    $auth_server_only = function () {
        return false;
    };

    // Идентификация и версионирование
    register_post_meta('post', 'tchp_content_id', [
        'type'              => 'string',
        'description'       => 'Постоянный внешний идентификатор материала',
        'single'            => true,
        'show_in_rest'      => [
            'schema' => [
                'type'      => 'string',
                'maxLength' => 100,
            ],
        ],
        'auth_callback'     => $auth_edit_post,
        'sanitize_callback' => 'sanitize_text_field',
    ]);

    register_post_meta('post', 'tchp_schema_version', [
        'type'              => 'string',
        'description'       => 'Версия схемы контракта статьи (1.0 или 1.1)',
        'single'            => true,
        'show_in_rest'      => [
            'schema' => [
                'type' => 'string',
                'enum' => ['1.0', '1.1'],
            ],
        ],
        'auth_callback'     => $auth_edit_post,
        'validate_callback' => function ($val) {
            $allowed = ['1.0', '1.1'];
            if (!in_array($val, $allowed, true)) {
                return new WP_Error(
                    'rest_invalid_param',
                    sprintf('Недопустимая версия схемы "%s". Допустимые: %s', esc_html($val), implode(', ', $allowed)),
                    ['status' => 400]
                );
            }
            return true;
        },
        'sanitize_callback' => 'sanitize_text_field',
    ]);

    // Паспорт статьи
    register_post_meta('post', 'tchp_reading_time', [
        'type'              => 'integer',
        'description'       => 'Время чтения статьи в минутах (1–60)',
        'single'            => true,
        'show_in_rest'      => [
            'schema' => [
                'type'    => 'integer',
                'minimum' => 1,
                'maximum' => 60,
            ],
        ],
        'auth_callback'     => $auth_edit_post,
        'validate_callback' => function ($val) {
            if (!is_numeric($val) || (int) $val < 1 || (int) $val > 60) {
                return new WP_Error(
                    'rest_invalid_param',
                    'Поле tchp_reading_time должно быть целым числом от 1 до 60 минут.',
                    ['status' => 400]
                );
            }
            return true;
        },
        'sanitize_callback' => 'absint',
    ]);

    register_post_meta('post', 'tchp_difficulty', [
        'type'              => 'string',
        'description'       => 'Уровень сложности (Базовый, Инженер, Эксперт, Практик)',
        'single'            => true,
        'show_in_rest'      => [
            'schema' => [
                'type' => 'string',
                'enum' => ['Базовый', 'Инженер', 'Эксперт', 'Практик'],
            ],
        ],
        'auth_callback'     => $auth_edit_post,
        'validate_callback' => function ($val) {
            $allowed = ['Базовый', 'Инженер', 'Эксперт', 'Практик'];
            if (!in_array($val, $allowed, true)) {
                return new WP_Error(
                    'rest_invalid_param',
                    sprintf('Недопустимый уровень сложности "%s". Допустимые: %s', esc_html($val), implode(', ', $allowed)),
                    ['status' => 400]
                );
            }
            return true;
        },
        'sanitize_callback' => 'sanitize_text_field',
    ]);

    register_post_meta('post', 'tchp_solder_alloy', [
        'type'              => 'string',
        'description'       => 'Идентификатор припоя из реестра (pos61, sac305, roze, vuda, universal и др.)',
        'single'            => true,
        'show_in_rest'      => [
            'schema' => [
                'type' => 'string',
                'enum' => tchp_get_canonical_alloys(),
            ],
        ],
        'auth_callback'     => $auth_edit_post,
        'validate_callback' => function ($val) {
            $normalized = tchp_normalize_solder_alloy($val);
            if (empty($normalized)) {
                $canonical = tchp_get_canonical_alloys();
                return new WP_Error(
                    'rest_invalid_param',
                    sprintf('Недопустимый припой "%s". Разрешенные канонические сплавы: %s', esc_html($val), implode(', ', $canonical)),
                    ['status' => 400]
                );
            }
            return true;
        },
        'sanitize_callback' => 'tchp_normalize_solder_alloy',
    ]);

    register_post_meta('post', 'tchp_temp_kind', [
        'type'              => 'string',
        'description'       => 'Тип температуры: station_setpoint, joint_temperature, reflow_profile',
        'single'            => true,
        'show_in_rest'      => [
            'schema' => [
                'type' => 'string',
                'enum' => ['station_setpoint', 'joint_temperature', 'reflow_profile'],
            ],
        ],
        'auth_callback'     => $auth_edit_post,
        'validate_callback' => function ($val) {
            $allowed = ['station_setpoint', 'joint_temperature', 'reflow_profile'];
            if (!in_array($val, $allowed, true)) {
                return new WP_Error(
                    'rest_invalid_param',
                    sprintf('Недопустимый тип температуры "%s". Допустимые: %s', esc_html($val), implode(', ', $allowed)),
                    ['status' => 400]
                );
            }
            return true;
        },
        'sanitize_callback' => 'sanitize_key',
    ]);

    register_post_meta('post', 'tchp_temp_range', [
        'type'              => 'string',
        'description'       => 'Рабочий диапазон температур',
        'single'            => true,
        'show_in_rest'      => [
            'schema' => [
                'type'      => 'string',
                'maxLength' => 100,
            ],
        ],
        'auth_callback'     => $auth_edit_post,
        'sanitize_callback' => 'sanitize_text_field',
    ]);

    register_post_meta('post', 'tchp_temp_peak', [
        'type'              => 'string',
        'description'       => 'Пиковая допустимая температура',
        'single'            => true,
        'show_in_rest'      => [
            'schema' => [
                'type'      => 'string',
                'maxLength' => 100,
            ],
        ],
        'auth_callback'     => $auth_edit_post,
        'sanitize_callback' => 'sanitize_text_field',
    ]);

    register_post_meta('post', 'tchp_standard', [
        'type'              => 'string',
        'description'       => 'Обозначение стандарта (ГОСТ 21931-76, IPC-A-610J, J-STD-004D)',
        'single'            => true,
        'show_in_rest'      => [
            'schema' => [
                'type'      => 'string',
                'maxLength' => 120,
            ],
        ],
        'auth_callback'     => $auth_edit_post,
        'sanitize_callback' => 'sanitize_text_field',
    ]);

    register_post_meta('post', 'tchp_standard_class', [
        'type'              => 'string',
        'description'       => 'Класс стандарта (КЛАСС 1, КЛАСС 2, КЛАСС 3)',
        'single'            => true,
        'show_in_rest'      => [
            'schema' => [
                'type'      => 'string',
                'maxLength' => 60,
            ],
        ],
        'auth_callback'     => $auth_edit_post,
        'sanitize_callback' => 'sanitize_text_field',
    ]);

    register_post_meta('post', 'tchp_standard_description', [
        'type'              => 'string',
        'description'       => 'Описание требований стандарта',
        'single'            => true,
        'show_in_rest'      => [
            'schema' => [
                'type'      => 'string',
                'maxLength' => 500,
            ],
        ],
        'auth_callback'     => $auth_edit_post,
        'sanitize_callback' => 'sanitize_text_field',
    ]);

    // Структурированные массивы (Tools, FAQ, Sources) с запретом additionalProperties
    register_post_meta('post', 'tchp_tools', [
        'type'              => 'array',
        'description'       => 'Список необходимой оснастки и инструментов',
        'single'            => true,
        'show_in_rest'      => [
            'schema' => [
                'type'  => 'array',
                'items' => [
                    'type'                 => 'object',
                    'required'             => ['name'],
                    'properties'           => [
                        'name'    => ['type' => 'string', 'minLength' => 1, 'pattern' => '\\S', 'maxLength' => 150],
                        'model'   => ['type' => 'string', 'maxLength' => 100],
                        'purpose' => ['type' => 'string', 'maxLength' => 250],
                    ],
                    'additionalProperties' => false,
                ],
            ],
        ],
        'auth_callback'     => $auth_edit_post,
        'validate_callback' => function ($val) {
            if (!is_array($val)) {
                return new WP_Error('rest_invalid_param', 'Поле tchp_tools должно быть массивом.', ['status' => 400]);
            }
            foreach ($val as $idx => $item) {
                if (!is_array($item) || empty($item['name']) || !is_string($item['name']) || trim($item['name']) === '') {
                    return new WP_Error('rest_invalid_param', sprintf('Элемент tchp_tools[%d] должен содержать непустое свойство "name".', $idx), ['status' => 400]);
                }
                $allowed_keys = ['name', 'model', 'purpose'];
                foreach (array_keys($item) as $k) {
                    if (!in_array($k, $allowed_keys, true)) {
                        return new WP_Error('rest_invalid_param', sprintf('Элемент tchp_tools[%d] содержит недопустимое свойство "%s".', $idx, esc_html($k)), ['status' => 400]);
                    }
                }
            }
            return true;
        },
        'sanitize_callback' => 'tchp_sanitize_tools_meta',
    ]);

    register_post_meta('post', 'tchp_faq_items', [
        'type'              => 'array',
        'description'       => 'Вопросы и ответы (FAQ)',
        'single'            => true,
        'show_in_rest'      => [
            'schema' => [
                'type'  => 'array',
                'items' => [
                    'type'                 => 'object',
                    'required'             => ['q', 'a'],
                    'properties'           => [
                        'q' => ['type' => 'string', 'minLength' => 1, 'pattern' => '\\S', 'maxLength' => 250],
                        'a' => ['type' => 'string', 'minLength' => 1, 'pattern' => '\\S', 'maxLength' => 2000],
                    ],
                    'additionalProperties' => false,
                ],
            ],
        ],
        'auth_callback'     => $auth_edit_post,
        'validate_callback' => function ($val) {
            if (!is_array($val)) {
                return new WP_Error('rest_invalid_param', 'Поле tchp_faq_items должно быть массивом.', ['status' => 400]);
            }
            foreach ($val as $idx => $item) {
                if (!is_array($item) || empty($item['q']) || empty($item['a']) || !is_string($item['q']) || !is_string($item['a']) || trim($item['q']) === '' || trim($item['a']) === '') {
                    return new WP_Error('rest_invalid_param', sprintf('Элемент tchp_faq_items[%d] должен содержать непустые свойства "q" и "a".', $idx), ['status' => 400]);
                }
                $allowed_keys = ['q', 'a'];
                foreach (array_keys($item) as $k) {
                    if (!in_array($k, $allowed_keys, true)) {
                        return new WP_Error('rest_invalid_param', sprintf('Элемент tchp_faq_items[%d] содержит недопустимое свойство "%s".', $idx, esc_html($k)), ['status' => 400]);
                    }
                }
            }
            return true;
        },
        'sanitize_callback' => 'tchp_sanitize_faq_meta',
    ]);

    register_post_meta('post', 'tchp_sources', [
        'type'              => 'array',
        'description'       => 'Источники, регламенты и стандарты',
        'single'            => true,
        'show_in_rest'      => [
            'schema' => [
                'type'  => 'array',
                'items' => [
                    'type'                 => 'object',
                    'required'             => ['title'],
                    'properties'           => [
                        'title'    => ['type' => 'string', 'minLength' => 1, 'pattern' => '\\S', 'maxLength' => 200],
                        'standard' => ['type' => 'string', 'maxLength' => 120],
                        'url'      => ['type' => 'string', 'format' => 'uri'],
                    ],
                    'additionalProperties' => false,
                ],
            ],
        ],
        'auth_callback'     => $auth_edit_post,
        'validate_callback' => function ($val) {
            if (!is_array($val)) {
                return new WP_Error('rest_invalid_param', 'Поле tchp_sources должно быть массивом.', ['status' => 400]);
            }
            foreach ($val as $idx => $item) {
                if (!is_array($item) || empty($item['title']) || !is_string($item['title']) || trim($item['title']) === '') {
                    return new WP_Error('rest_invalid_param', sprintf('Элемент tchp_sources[%d] должен содержать непустое свойство "title".', $idx), ['status' => 400]);
                }
                $allowed_keys = ['title', 'standard', 'url'];
                foreach (array_keys($item) as $k) {
                    if (!in_array($k, $allowed_keys, true)) {
                        return new WP_Error('rest_invalid_param', sprintf('Элемент tchp_sources[%d] содержит недопустимое свойство "%s".', $idx, esc_html($k)), ['status' => 400]);
                    }
                }
            }
            return true;
        },
        'sanitize_callback' => 'tchp_sanitize_sources_meta',
    ]);

    // Редакционные мета-поля
    register_post_meta('post', 'tchp_review_status', [
        'type'              => 'string',
        'description'       => 'Статус редакционной проверки (unreviewed, in_review, verified)',
        'single'            => true,
        'show_in_rest'      => [
            'schema' => [
                'type' => 'string',
                'enum' => ['unreviewed', 'in_review', 'verified'],
            ],
        ],
        'auth_callback'     => function ($allowed, $meta_key, $post_id, $user_id) {
            return tchp_can_user_review_post($user_id, $post_id);
        },
        'validate_callback' => function ($val) {
            $allowed = ['unreviewed', 'in_review', 'verified'];
            if (!in_array($val, $allowed, true)) {
                return new WP_Error('rest_invalid_param', sprintf('tchp_review_status должно быть одним из: %s', implode(', ', $allowed)), ['status' => 400]);
            }
            return true;
        },
        'sanitize_callback' => function ($val) {
            $allowed = ['unreviewed', 'in_review', 'verified'];
            return in_array($val, $allowed, true) ? $val : 'unreviewed';
        },
    ]);

    // Серверные неизменяемые напрямую поля проверки (вычисляются только сервером)
    register_post_meta('post', 'tchp_reviewer_id', [
        'type'          => 'integer',
        'description'   => 'ID проверившего редактора (WP User ID)',
        'single'        => true,
        'show_in_rest'  => true,
        'auth_callback' => $auth_server_only,
    ]);

    register_post_meta('post', 'tchp_reviewed_at', [
        'type'          => 'string',
        'description'   => 'Дата и время проверки в формате ISO 8601',
        'single'        => true,
        'show_in_rest'  => true,
        'auth_callback' => $auth_server_only,
    ]);

    register_post_meta('post', 'tchp_reviewed_content_hash', [
        'type'          => 'string',
        'description'   => 'Серверный отпечаток проверенного содержимого статьи',
        'single'        => true,
        'show_in_rest'  => true,
        'auth_callback' => $auth_server_only,
    ]);

    register_post_meta('post', 'tchp_review_outdated', [
        'type'          => 'string',
        'description'   => 'Флаг устаревания проверки после изменения контента (1 или пусто)',
        'single'        => true,
        'show_in_rest'  => true,
        'auth_callback' => $auth_server_only,
    ]);
});

/**
 * Санитизация инструментов
 */
function tchp_sanitize_tools_meta($tools) {
    if (empty($tools)) {
        return [];
    }
    if (is_string($tools)) {
        $decoded = json_decode($tools, true);
        if (json_last_error() === JSON_ERROR_NONE && is_array($decoded)) {
            $tools = $decoded;
        } else {
            $lines = array_map('trim', explode(',', $tools));
            $tools = array_map(function ($t) { return ['name' => $t, 'model' => '', 'purpose' => '']; }, $lines);
        }
    }
    if (!is_array($tools)) {
        return [];
    }
    $clean = [];
    foreach ($tools as $item) {
        if (is_string($item) && trim($item) !== '') {
            $clean[] = [
                'name'    => sanitize_text_field(trim($item)),
                'model'   => '',
                'purpose' => '',
            ];
        } elseif (is_array($item) && !empty($item['name'])) {
            $clean[] = [
                'name'    => sanitize_text_field($item['name']),
                'model'   => isset($item['model']) ? sanitize_text_field($item['model']) : '',
                'purpose' => isset($item['purpose']) ? sanitize_text_field($item['purpose']) : '',
            ];
        }
    }
    return $clean;
}

/**
 * Санитизация FAQ
 */
function tchp_sanitize_faq_meta($faq) {
    if (empty($faq)) {
        return [];
    }
    if (is_string($faq)) {
        $decoded = json_decode($faq, true);
        if (json_last_error() === JSON_ERROR_NONE && is_array($decoded)) {
            $faq = $decoded;
        } else {
            return [];
        }
    }
    if (!is_array($faq)) {
        return [];
    }
    $clean = [];
    foreach ($faq as $item) {
        if (is_array($item) && !empty($item['q']) && !empty($item['a'])) {
            $clean[] = [
                'q' => wp_strip_all_tags(trim($item['q'])),
                'a' => wp_strip_all_tags(trim($item['a'])),
            ];
        }
    }
    return $clean;
}

/**
 * Санитизация источников
 */
function tchp_sanitize_sources_meta($sources) {
    if (empty($sources)) {
        return [];
    }
    if (is_string($sources)) {
        $decoded = json_decode($sources, true);
        if (json_last_error() === JSON_ERROR_NONE && is_array($decoded)) {
            $sources = $decoded;
        } else {
            return [];
        }
    }
    if (!is_array($sources)) {
        return [];
    }
    $clean = [];
    foreach ($sources as $item) {
        if (is_array($item) && !empty($item['title'])) {
            $clean[] = [
                'title'    => sanitize_text_field($item['title']),
                'standard' => isset($item['standard']) ? sanitize_text_field($item['standard']) : '',
                'url'      => isset($item['url']) ? esc_url_raw($item['url']) : '',
            ];
        }
    }
    return $clean;
}

/**
 * 4. Серверный расчет отпечатка проверяемого контента статьи
 * Включает: заголовок, текст, лид, инструменты, FAQ, источники, канонический припой,
 * температурный режим, стандарт, класс и ОПИСАНИЕ СТАНДАРТА.
 */
function tchp_calculate_article_hash($post_id) {
    if (is_array($post_id)) {
        $data     = $post_id;
        $title    = trim((string)($data['title'] ?? ''));
        $content  = trim((string)($data['content_html'] ?? ($data['content'] ?? '')));
        $excerpt  = trim((string)($data['excerpt'] ?? ''));

        $tools    = tchp_sanitize_tools_meta($data['tools'] ?? ($data['tchp_tools'] ?? []));
        $faq      = tchp_sanitize_faq_meta($data['faq'] ?? ($data['tchp_faq_items'] ?? []));
        $sources  = tchp_sanitize_sources_meta($data['sources'] ?? ($data['tchp_sources'] ?? []));

        $alloy    = tchp_normalize_solder_alloy((string)($data['solder_alloy'] ?? ($data['alloy'] ?? ($data['tchp_solder_alloy'] ?? ''))));
        $temp_data = is_array($data['temp_data'] ?? null) ? $data['temp_data'] : [];
        $t_kind   = (string)($temp_data['kind'] ?? ($data['t_kind'] ?? ($data['tchp_temp_kind'] ?? '')));
        $t_range  = (string)($temp_data['range'] ?? ($data['t_range'] ?? ($data['tchp_temp_range'] ?? '')));
        $t_peak   = (string)($temp_data['peak'] ?? ($data['t_peak'] ?? ($data['tchp_temp_peak'] ?? '')));

        $std_data = is_array($data['standard_data'] ?? null) ? $data['standard_data'] : [];
        $std      = (string)($std_data['standard'] ?? ($data['standard'] ?? ($data['tchp_standard'] ?? '')));
        $std_cls  = (string)($std_data['class'] ?? ($data['std_class'] ?? ($data['tchp_standard_class'] ?? '')));
        $std_desc = (string)($std_data['description'] ?? ($data['standard_desc'] ?? ($data['tchp_standard_description'] ?? '')));

        $fingerprint_data = [
            'title'         => $title,
            'content'       => $content,
            'excerpt'       => $excerpt,
            'tools'         => $tools,
            'faq'           => $faq,
            'sources'       => $sources,
            'alloy'         => $alloy,
            't_kind'        => $t_kind,
            't_range'       => $t_range,
            't_peak'        => $t_peak,
            'standard'      => $std,
            'std_class'     => $std_cls,
            'standard_desc' => $std_desc,
        ];

        return hash('sha256', json_encode($fingerprint_data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    }

    $post = get_post($post_id);
    if (!$post) {
        return '';
    }

    $title   = trim(get_the_title($post_id));
    $content = trim($post->post_content);
    $excerpt = trim($post->post_excerpt);

    $tools   = tchp_get_article_tools($post_id);
    $faq     = tchp_get_article_faq($post_id);
    $sources = tchp_get_article_sources($post_id);

    $alloy     = tchp_normalize_solder_alloy((string) get_post_meta($post_id, 'tchp_solder_alloy', true));
    $t_kind    = (string) get_post_meta($post_id, 'tchp_temp_kind', true);
    $t_range   = (string) get_post_meta($post_id, 'tchp_temp_range', true);
    $t_peak    = (string) get_post_meta($post_id, 'tchp_temp_peak', true);
    $std       = (string) get_post_meta($post_id, 'tchp_standard', true);
    $std_cls   = (string) get_post_meta($post_id, 'tchp_standard_class', true);
    $std_desc  = (string) get_post_meta($post_id, 'tchp_standard_description', true);

    $fingerprint_data = [
        'title'         => $title,
        'content'       => $content,
        'excerpt'       => $excerpt,
        'tools'         => $tools,
        'faq'           => $faq,
        'sources'       => $sources,
        'alloy'         => $alloy,
        't_kind'        => $t_kind,
        't_range'       => $t_range,
        't_peak'        => $t_peak,
        'standard'      => $std,
        'std_class'     => $std_cls,
        'standard_desc' => $std_desc,
    ];

    return hash('sha256', json_encode($fingerprint_data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
}

/**
 * 5. Проверка и автоматический сброс устаревшей проверки при изменении контента
 */
function tchp_verify_content_fingerprint_after_save($post_id, $post, $update) {
    if (wp_is_post_revision($post_id) || wp_is_post_autosave($post_id)) {
        return;
    }
    if ($post->post_type !== 'post') {
        return;
    }

    $current_status = get_post_meta($post_id, 'tchp_review_status', true);
    if ($current_status !== 'verified') {
        return;
    }

    $reviewed_hash = get_post_meta($post_id, 'tchp_reviewed_content_hash', true);
    if (empty($reviewed_hash)) {
        return;
    }

    $current_hash = tchp_calculate_article_hash($post_id);
    if ($current_hash !== $reviewed_hash) {
        // Контент изменился после верификации — помечаем как требующий повторной проверки
        update_post_meta($post_id, 'tchp_review_status', 'in_review');
        update_post_meta($post_id, 'tchp_review_outdated', '1');
    }
}
add_action('wp_after_insert_post', 'tchp_verify_content_fingerprint_after_save', 20, 3);
add_action('rest_after_insert_post', function ($post, $request, $creating) {
    $post_obj = get_post($post->ID);
    if ($post_obj) {
        tchp_verify_content_fingerprint_after_save($post->ID, $post_obj, true);
    }
}, 20, 3);

/**
 * 6. Нормализаторы данных (с поддержкой миграции и различия «нет» vs «очищено»)
 */
function tchp_get_article_tools($post_id) {
    if (metadata_exists('post', $post_id, 'tchp_tools')) {
        $meta = get_post_meta($post_id, 'tchp_tools', true);
        if ($meta === '' || $meta === [] || $meta === false) {
            return [];
        }
        return tchp_sanitize_tools_meta($meta);
    }

    if (metadata_exists('post', $post_id, 'tchp_tools_needed')) {
        $needed = get_post_meta($post_id, 'tchp_tools_needed', true);
        if ($needed === '' || $needed === [] || $needed === false) {
            return [];
        }
        return tchp_sanitize_tools_meta($needed);
    }

    $post_slug = get_post_field('post_name', $post_id);
    if (function_exists('get_lesson_by_slug')) {
        $lesson = get_lesson_by_slug($post_slug);
        if (!empty($lesson['required_tools'])) {
            $tools = [];
            foreach ($lesson['required_tools'] as $name => $desc) {
                $tools[] = [
                    'name'    => (string) $name,
                    'model'   => '',
                    'purpose' => (string) $desc,
                ];
            }
            return $tools;
        }
    }

    return [];
}

function tchp_get_article_faq($post_id) {
    if (metadata_exists('post', $post_id, 'tchp_faq_items')) {
        $meta = get_post_meta($post_id, 'tchp_faq_items', true);
        if ($meta === '' || $meta === [] || $meta === false) {
            return [];
        }
        return tchp_sanitize_faq_meta($meta);
    }
    return [];
}

function tchp_get_article_sources($post_id) {
    if (metadata_exists('post', $post_id, 'tchp_sources')) {
        $meta = get_post_meta($post_id, 'tchp_sources', true);
        if ($meta === '' || $meta === [] || $meta === false) {
            return [];
        }
        return tchp_sanitize_sources_meta($meta);
    }
    return [];
}

/**
 * Получить редакционные данные статьи (с полной проверкой 5 условий валидности)
 */
function tchp_get_editorial_data($post_id) {
    $status      = (string) get_post_meta($post_id, 'tchp_review_status', true) ?: 'unreviewed';
    $reviewer_id = (int) get_post_meta($post_id, 'tchp_reviewer_id', true);
    $reviewed_at = (string) get_post_meta($post_id, 'tchp_reviewed_at', true);
    $is_outdated = (bool) get_post_meta($post_id, 'tchp_review_outdated', true);
    $stored_hash = (string) get_post_meta($post_id, 'tchp_reviewed_content_hash', true);

    $reviewer_name = '';
    if ($reviewer_id > 0 && function_exists('get_userdata')) {
        $user = get_userdata($reviewer_id);
        if ($user) {
            $reviewer_name = $user->display_name ?: $user->user_login;
        }
    }

    $current_hash = tchp_calculate_article_hash($post_id);

    // 5 условий для утвержденной верификации:
    // 1) Статус строго 'verified'
    // 2) Сохраненный отпечаток не пустой
    // 3) ID проверившего редактора > 0
    // 4) Дата проверки заполнена
    // 5) Флаг устаревания не взведен И текущий отпечаток совпадает с проверенным
    $is_verified = (
        $status === 'verified' &&
        !empty($stored_hash) &&
        $reviewer_id > 0 &&
        !empty($reviewed_at) &&
        !$is_outdated &&
        ($current_hash === $stored_hash)
    );

    return [
        'status'        => $status,
        'reviewer_id'   => $reviewer_id,
        'reviewer_name' => $reviewer_name,
        'reviewed_at'   => $reviewed_at,
        'stored_hash'   => $stored_hash,
        'current_hash'  => $current_hash,
        'is_outdated'   => $is_outdated || ($status === 'verified' && $stored_hash !== $current_hash),
        'is_verified'   => $is_verified,
    ];
}

/**
 * 7. Определение владельца SEO Schema.org (Rank Math vs Theme)
 * Не отключает разметку темы, пока Rank Math фактически не активен и модуль rich-snippet не включен.
 */
function tchp_should_render_theme_schema($post_id = 0) {
    // 1. Проверяем официальный API Rank Math, если он доступен
    if (class_exists('\\RankMath\\Helper') && method_exists('\\RankMath\\Helper', 'is_module_active')) {
        if (\RankMath\Helper::is_module_active('rich-snippet')) {
            return false; // Модуль разметки активен — тему отключаем
        }
        return true; // Rank Math активен, но модуль rich-snippet отключен — тема выводит резерв
    }

    // 2. Фоллбек по опции rank_math_modules (в WP это обычный индексный список строк)
    if (class_exists('RankMath')) {
        $modules = get_option('rank_math_modules', []);
        if (is_array($modules) && in_array('rich-snippet', $modules, true)) {
            return false;
        }
        return true;
    }

    // 3. Плагин Rank Math не установлен/не активен — тема выводит резервную схему
    return true;
}

/**
 * 8. Выделенный REST API Endpoint для подтверждения редакционной проверки (ОТК)
 * POST /wp-json/tchp/v1/posts/{id}/verify
 */
add_action('rest_api_init', function () {
    register_rest_route('tchp/v1', '/posts/(?P<id>\d+)/verify', [
        'methods'             => 'POST',
        'callback'            => 'tchp_rest_verify_post',
        'permission_callback' => function ($request) {
            $post_id = is_object($request) && method_exists($request, 'get_param') ? (int) $request->get_param('id') : (int) ($request['id'] ?? 0);
            return tchp_can_user_review_post(get_current_user_id(), $post_id);
        },
        'args' => [
            'id' => [
                'validate_callback' => function ($param) {
                    return is_numeric($param) && get_post((int) $param);
                },
            ],
        ],
    ]);
});

function tchp_rest_verify_post($request) {
    $post_id = is_object($request) && method_exists($request, 'get_param') ? (int) $request->get_param('id') : (int) ($request['id'] ?? 0);
    $user_id = get_current_user_id();

    // 1. Проверка прав
    if (!tchp_can_user_review_post($user_id, $post_id)) {
        return new WP_Error('rest_forbidden', 'Недостаточно прав для подтверждения проверки.', ['status' => 403]);
    }

    // 2. Получение expected_hash
    $params = $request->get_json_params();
    if (!is_array($params)) {
        $params = $request->get_params();
    }
    $expected_hash = isset($params['expected_hash']) ? sanitize_text_field($params['expected_hash']) : '';

    if (empty($expected_hash)) {
        return new WP_Error(
            'tchp_missing_expected_hash',
            'Параметр expected_hash обязателен для подтверждения редакции.',
            ['status' => 400]
        );
    }

    // 3. Расчет актуального отпечатка статьи
    $current_hash = tchp_calculate_article_hash($post_id);

    // 4. Сравнение с expected_hash (при несовпадении — 409 Conflict без изменения полей!)
    if ($expected_hash !== $current_hash) {
        return new WP_Error(
            'tchp_hash_conflict',
            sprintf('Версия статьи была изменена. Ожидался отпечаток %s, текущий: %s', $expected_hash, $current_hash),
            [
                'status'        => 409,
                'expected_hash' => $expected_hash,
                'current_hash'  => $current_hash,
            ]
        );
    }

    // 5. Отпечаток строго совпадает — применяем подтверждение
    update_post_meta($post_id, 'tchp_review_status', 'verified');
    update_post_meta($post_id, 'tchp_reviewer_id', $user_id);
    update_post_meta($post_id, 'tchp_reviewed_at', current_time('c'));
    delete_post_meta($post_id, 'tchp_review_outdated');
    update_post_meta($post_id, 'tchp_reviewed_content_hash', $current_hash);

    $editorial = tchp_get_editorial_data($post_id);
    return rest_ensure_response([
        'success'   => true,
        'post_id'   => $post_id,
        'hash'      => $current_hash,
        'editorial' => $editorial,
    ]);
}

/**
 * 9. Интерфейс управления полями в админке WordPress (Meta Boxes)
 */
add_action('add_meta_boxes', function () {
    add_meta_box(
        'tchp_article_spec_box',
        '🔬 Паспорт статьи // Точка Плавления',
        'tchp_render_article_spec_box',
        'post',
        'normal',
        'high'
    );

    add_meta_box(
        'tchp_article_editorial_box',
        '🛡️ Редакционная проверка (ОТК)',
        'tchp_render_article_editorial_box',
        'post',
        'side',
        'high'
    );
});

/**
 * Рендер метабокса характеристик, инструментов, FAQ и источников
 */
function tchp_render_article_spec_box($post) {
    wp_nonce_field('tchp_save_spec_box', 'tchp_spec_nonce');

    $post_id   = $post->ID;
    $diff      = get_post_meta($post_id, 'tchp_difficulty', true) ?: 'Инженер';
    $alloy_raw = trim((string) get_post_meta($post_id, 'tchp_solder_alloy', true));
    $alloy     = $alloy_raw !== '' ? tchp_normalize_solder_alloy($alloy_raw) : 'none';
    if ($alloy === '') {
        $alloy = 'none';
    }
    $t_kind    = get_post_meta($post_id, 'tchp_temp_kind', true) ?: 'joint_temperature';
    $t_range   = get_post_meta($post_id, 'tchp_temp_range', true) ?: '';
    $t_peak    = get_post_meta($post_id, 'tchp_temp_peak', true) ?: '';
    $temp_applicable = ($t_range !== '' || $t_peak !== '');
    $standard  = get_post_meta($post_id, 'tchp_standard', true) ?: '';
    $std_class = get_post_meta($post_id, 'tchp_standard_class', true) ?: '';
    $std_desc  = get_post_meta($post_id, 'tchp_standard_description', true) ?: '';
    $tools     = tchp_get_article_tools($post_id);
    $faq       = tchp_get_article_faq($post_id);
    $sources   = tchp_get_article_sources($post_id);
    ?>
    <style>
      .tchp-meta-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: 12px; margin-bottom: 16px; }
      .tchp-meta-field label { display: block; font-weight: 600; margin-bottom: 4px; font-size: 12px; }
      .tchp-meta-field input, .tchp-meta-field select { width: 100%; }
      .tchp-table { width: 100%; border-collapse: collapse; margin-top: 8px; font-size: 13px; }
      .tchp-table th, .tchp-table td { padding: 6px 8px; border: 1px solid #ddd; text-align: left; }
      .tchp-table th { background: #f9f9f9; }
      .tchp-btn-del { color: #d63638; cursor: pointer; text-decoration: underline; background: none; border: none; }
      .tchp-section-h { font-size: 14px; font-weight: 700; margin: 18px 0 8px; border-bottom: 1px solid #eee; padding-bottom: 4px; }
    </style>

    <div class="tchp-meta-grid">
      <div class="tchp-meta-field">
        <label for="tchp_difficulty">Уровень сложности:</label>
        <select name="tchp_difficulty" id="tchp_difficulty">
          <option value="Базовый" <?= selected($diff, 'Базовый', false) ?>>Базовый</option>
          <option value="Практик" <?= selected($diff, 'Практик', false) ?>>Практик</option>
          <option value="Инженер" <?= selected($diff, 'Инженер', false) ?>>Инженер</option>
          <option value="Эксперт" <?= selected($diff, 'Эксперт', false) ?>>Эксперт</option>
        </select>
      </div>

      <div class="tchp-meta-field">
        <label for="tchp_solder_alloy">Припой (канонический реестр):</label>
        <select name="tchp_solder_alloy" id="tchp_solder_alloy">
          <option value="none" <?= selected($alloy, 'none', false) ?>>— не применимо (статья не про конкретный сплав) —</option>
          <option value="pos61" <?= selected($alloy, 'pos61', false) ?>>ПОС-61 (183–190 °C)</option>
          <option value="sn63pb37" <?= selected($alloy, 'sn63pb37', false) ?>>Sn63Pb37 (183 °C эвтектика)</option>
          <option value="pos40" <?= selected($alloy, 'pos40', false) ?>>ПОС-40 (183–238 °C)</option>
          <option value="sac305" <?= selected($alloy, 'sac305', false) ?>>SAC305 (217–220 °C)</option>
          <option value="sac405" <?= selected($alloy, 'sac405', false) ?>>SAC405 (217–220 °C)</option>
          <option value="sn42bi58" <?= selected($alloy, 'sn42bi58', false) ?>>Sn42Bi58 (138 °C)</option>
          <option value="snbiago" <?= selected($alloy, 'snbiago', false) ?>>SnBiAg (138–140 °C)</option>
          <option value="roze" <?= selected($alloy, 'roze', false) ?>>Сплав Розе (94 °C)</option>
          <option value="vuda" <?= selected($alloy, 'vuda', false) ?>>Сплав Вуда (68–72 °C)</option>
          <option value="universal" <?= selected($alloy, 'universal', false) ?>>Универсальный / Обзор регламента</option>
        </select>
      </div>

      <div class="tchp-meta-field" style="grid-column: 1 / -1;">
        <label style="display:flex; align-items:center; gap:6px; font-weight:600;">
          <input type="checkbox" name="tchp_temp_applicable" id="tchp_temp_applicable" value="1" <?= $temp_applicable ? 'checked' : '' ?>>
          Температурный режим применим к этой статье
        </label>
        <p class="description" style="margin:2px 0 0; font-size:11px;">Не для каждой темы: статьи про оборудование, химию или организацию места могут быть без температур.</p>
      </div>

      <div id="tchp-temp-fields" style="<?= $temp_applicable ? 'display: contents;' : 'display: none;' ?>">
      <div class="tchp-meta-field">
        <label for="tchp_temp_kind">Тип температуры:</label>
        <select name="tchp_temp_kind" id="tchp_temp_kind">
          <option value="joint_temperature" <?= selected($t_kind, 'joint_temperature', false) ?>>Температура соединения (пайки)</option>
          <option value="station_setpoint" <?= selected($t_kind, 'station_setpoint', false) ?>>Уставка станции (жала/фена)</option>
          <option value="reflow_profile" <?= selected($t_kind, 'reflow_profile', false) ?>>Профиль оплавления (печь/стол)</option>
        </select>
      </div>

      <div class="tchp-meta-field">
        <label for="tchp_temp_range">Рабочий диапазон:</label>
        <input type="text" name="tchp_temp_range" id="tchp_temp_range" value="<?= esc_attr($t_range) ?>" placeholder="напр. 217 – 235 °C">
      </div>

      <div class="tchp-meta-field">
        <label for="tchp_temp_peak">Пиковая допустимая T:</label>
        <input type="text" name="tchp_temp_peak" id="tchp_temp_peak" value="<?= esc_attr($t_peak) ?>" placeholder="напр. 245 °C">
      </div>
      </div><!-- /#tchp-temp-fields -->

      <div class="tchp-meta-field">
        <label for="tchp_standard">Стандарт:</label>
        <input type="text" name="tchp_standard" id="tchp_standard" value="<?= esc_attr($standard) ?>" placeholder="напр. IPC-A-610J" list="tchp-standard-presets">
        <datalist id="tchp-standard-presets">
          <option value="IPC-A-610J"></option>
          <option value="J-STD-001J"></option>
          <option value="J-STD-020E"></option>
          <option value="J-STD-004D"></option>
          <option value="IPC-7525C"></option>
          <option value="IPC-7093"></option>
          <option value="IPC-7095D"></option>
          <option value="ГОСТ 21931-76"></option>
          <option value="ГОСТ 21930-76"></option>
          <option value="ANSI/ESD S20.20"></option>
          <option value="IEC 61010-1"></option>
        </datalist>
      </div>

      <div class="tchp-meta-field">
        <label for="tchp_standard_class">Класс стандарта:</label>
        <input type="text" name="tchp_standard_class" id="tchp_standard_class" value="<?= esc_attr($std_class) ?>" placeholder="напр. КЛАСС 2">
      </div>
    </div>

    <div class="tchp-meta-field" style="margin-bottom:16px;">
      <label for="tchp_standard_description">Описание требований стандарта:</label>
      <input type="text" name="tchp_standard_description" id="tchp_standard_description" value="<?= esc_attr($std_desc) ?>" style="width:100%;" placeholder="Краткое описание требований и допусков стандарта">
    </div>

    <!-- Инструменты -->
    <div class="tchp-section-h">🛠️ Оснастка и инструменты</div>
    <table class="tchp-table" id="tchp-tools-table">
      <thead>
        <tr>
          <th style="width: 35%;">Название</th>
          <th style="width: 30%;">Модель/Марка</th>
          <th>Назначение</th>
          <th style="width: 40px;"></th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($tools as $idx => $tool): ?>
          <tr>
            <td><input type="text" name="tchp_tools[<?= $idx ?>][name]" value="<?= esc_attr($tool['name']) ?>" style="width:100%;"></td>
            <td><input type="text" name="tchp_tools[<?= $idx ?>][model]" value="<?= esc_attr($tool['model']) ?>" style="width:100%;"></td>
            <td><input type="text" name="tchp_tools[<?= $idx ?>][purpose]" value="<?= esc_attr($tool['purpose']) ?>" style="width:100%;"></td>
            <td><button type="button" class="tchp-btn-del" onclick="this.closest('tr').remove()">Удалить</button></td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
    <p><button type="button" class="button" onclick="tchpAddToolRow()">+ Добавить инструмент</button></p>

    <!-- FAQ -->
    <div class="tchp-section-h">❓ Часто задаваемые вопросы (FAQ)</div>
    <div id="tchp-faq-container">
      <?php foreach ($faq as $idx => $f): ?>
        <div style="border:1px solid #ddd; padding:8px; margin-bottom:8px; background:#fff;">
          <p style="margin:0 0 4px;"><b>Вопрос:</b> <input type="text" name="tchp_faq[<?= $idx ?>][q]" value="<?= esc_attr($f['q']) ?>" style="width:100%;"></p>
          <p style="margin:0 0 4px;"><b>Ответ:</b> <textarea name="tchp_faq[<?= $idx ?>][a]" rows="2" style="width:100%;"><?= esc_textarea($f['a']) ?></textarea></p>
          <button type="button" class="tchp-btn-del" onclick="this.closest('div').remove()">Удалить вопрос</button>
        </div>
      <?php endforeach; ?>
    </div>
    <p><button type="button" class="button" onclick="tchpAddFaqItem()">+ Добавить вопрос</button></p>

    <!-- Источники -->
    <div class="tchp-section-h">📚 Источники и регламенты</div>
    <table class="tchp-table" id="tchp-sources-table">
      <thead>
        <tr>
          <th style="width: 40%;">Название</th>
          <th style="width: 25%;">Стандарт</th>
          <th>URL</th>
          <th style="width: 40px;"></th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($sources as $idx => $src): ?>
          <tr>
            <td><input type="text" name="tchp_sources[<?= $idx ?>][title]" value="<?= esc_attr($src['title']) ?>" style="width:100%;"></td>
            <td><input type="text" name="tchp_sources[<?= $idx ?>][standard]" value="<?= esc_attr($src['standard']) ?>" style="width:100%;"></td>
            <td><input type="url" name="tchp_sources[<?= $idx ?>][url]" value="<?= esc_attr($src['url']) ?>" style="width:100%;"></td>
            <td><button type="button" class="tchp-btn-del" onclick="this.closest('tr').remove()">Удалить</button></td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
    <p><button type="button" class="button" onclick="tchpAddSourceRow()">+ Добавить источник</button></p>

    <script>
      function tchpAddToolRow() {
        const tbody = document.querySelector('#tchp-tools-table tbody');
        const idx = Date.now();
        const tr = document.createElement('tr');
        tr.innerHTML = `
          <td><input type="text" name="tchp_tools[${idx}][name]" value="" style="width:100%;"></td>
          <td><input type="text" name="tchp_tools[${idx}][model]" value="" style="width:100%;"></td>
          <td><input type="text" name="tchp_tools[${idx}][purpose]" value="" style="width:100%;"></td>
          <td><button type="button" class="tchp-btn-del" onclick="this.closest('tr').remove()">Удалить</button></td>
        `;
        tbody.appendChild(tr);
      }

      function tchpAddFaqItem() {
        const c = document.getElementById('tchp-faq-container');
        const idx = Date.now();
        const div = document.createElement('div');
        div.style = 'border:1px solid #ddd; padding:8px; margin-bottom:8px; background:#fff;';
        div.innerHTML = `
          <p style="margin:0 0 4px;"><b>Вопрос:</b> <input type="text" name="tchp_faq[${idx}][q]" value="" style="width:100%;"></p>
          <p style="margin:0 0 4px;"><b>Ответ:</b> <textarea name="tchp_faq[${idx}][a]" rows="2" style="width:100%;"></textarea></p>
          <button type="button" class="tchp-btn-del" onclick="this.closest('div').remove()">Удалить вопрос</button>
        `;
        c.appendChild(div);
      }

      function tchpAddSourceRow() {
        const tbody = document.querySelector('#tchp-sources-table tbody');
        const idx = Date.now();
        const tr = document.createElement('tr');
        tr.innerHTML = `
          <td><input type="text" name="tchp_sources[${idx}][title]" value="" style="width:100%;"></td>
          <td><input type="text" name="tchp_sources[${idx}][standard]" value="" style="width:100%;"></td>
          <td><input type="url" name="tchp_sources[${idx}][url]" value="" style="width:100%;"></td>
          <td><button type="button" class="tchp-btn-del" onclick="this.closest('tr').remove()">Удалить</button></td>
        `;
        tbody.appendChild(tr);
      }
    </script>
    <?php
}

/**
 * Рендер метабокса редакционной проверки (ОТК)
 */
function tchp_render_article_editorial_box($post) {
    wp_nonce_field('tchp_save_editorial_box', 'tchp_editorial_nonce');

    $post_id    = $post->ID;
    $editorial  = tchp_get_editorial_data($post_id);
    $can_review = tchp_can_user_review_post(get_current_user_id(), $post_id);
    ?>
    <div style="font-size:12px; line-height:1.5;">
      <?php if ($editorial['is_verified']): ?>
        <div style="background:#e6f4ea; color:#137333; padding:8px; border-radius:4px; font-weight:bold; margin-bottom:10px;">
          ✓ Утверждено ОТК (Все 5 условий соблюдены)
        </div>
      <?php elseif ($editorial['is_outdated']): ?>
        <div style="background:#fef7e0; color:#b06000; padding:8px; border-radius:4px; font-weight:bold; margin-bottom:10px;">
          ⚠️ Проверка устарела (контент был изменен)
        </div>
      <?php else: ?>
        <div style="background:#f1f3f4; color:#5f6368; padding:8px; border-radius:4px; font-weight:bold; margin-bottom:10px;">
          ⏳ Редакционная проверка не завершена
        </div>
      <?php endif; ?>

      <p style="margin:4px 0;"><b>Статус:</b> <code><?= esc_html($editorial['status']) ?></code></p>
      <?php if (!empty($editorial['reviewer_name'])): ?>
        <p style="margin:4px 0;"><b>Проверил:</b> <?= esc_html($editorial['reviewer_name']) ?> (ID: <?= (int)$editorial['reviewer_id'] ?>)</p>
      <?php endif; ?>
      <?php if (!empty($editorial['reviewed_at'])): ?>
        <p style="margin:4px 0;"><b>Дата проверки:</b> <?= esc_html(date_i18n('d.m.Y H:i', strtotime($editorial['reviewed_at']))) ?></p>
      <?php endif; ?>
      <?php if (!empty($editorial['stored_hash'])): ?>
        <p style="margin:4px 0; word-break:break-all;"><b>Хэш проверки:</b> <code style="font-size:10px;"><?= esc_html(substr($editorial['stored_hash'], 0, 16)) ?>…</code></p>
      <?php endif; ?>

      <hr style="margin:10px 0; border:0; border-top:1px solid #ddd;">

      <?php if ($can_review): ?>
        <div style="margin-bottom:8px;">
          <label for="tchp_review_status" style="display:block; font-weight:600; margin-bottom:4px;">Изменить рабочий статус:</label>
          <select name="tchp_review_status" id="tchp_review_status" style="width:100%;">
            <option value="unreviewed" <?= selected($editorial['status'], 'unreviewed', false) ?>>Не проверено (unreviewed)</option>
            <option value="in_review" <?= selected($editorial['status'], 'in_review', false) ?>>На проверке (in_review)</option>
            <?php if ($editorial['is_verified']): ?>
              <option value="verified" selected>Утверждено ОТК (verified)</option>
            <?php endif; ?>
          </select>
          <p class="description" style="margin:4px 0 0; font-size:11px;">Обычное сохранение статьи НЕ подтверждает верификацию.</p>
        </div>

        <div style="margin-top:12px; padding-top:10px; border-top:1px dashed #ccc;">
          <input type="hidden" name="tchp_expected_hash" value="<?= esc_attr($editorial['current_hash']) ?>">
          <button type="submit" name="tchp_action_verify_now" value="1" class="button button-primary" style="width:100%; text-align:center;">
            🛡️ Подтвердить проверку (ОТК)
          </button>
          <p class="description" style="margin:4px 0 0; font-size:11px; color:#137333;">
            Подтверждает текущую сохранённую редакцию статьи.
          </p>
        </div>
      <?php else: ?>
        <p class="description" style="color:#d93025;">У вас нет права <code>tchp_review_content</code> для утверждения проверки статьи.</p>
      <?php endif; ?>
    </div>
    <?php
}

/**
 * 10. Сохранение данных метабоксов из панели админки
 * Разделение «Сохранить черновик / запись» и «Подтвердить редакционную проверку».
 */
add_action('save_post', function ($post_id) {
    if (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) {
        return;
    }
    if (wp_is_post_revision($post_id)) {
        return;
    }
    if (!current_user_can('edit_post', $post_id)) {
        return;
    }

    // Сохранение паспорта статьи
    if (isset($_POST['tchp_spec_nonce']) && wp_verify_nonce($_POST['tchp_spec_nonce'], 'tchp_save_spec_box')) {
        if (isset($_POST['tchp_difficulty'])) {
            update_post_meta($post_id, 'tchp_difficulty', sanitize_text_field($_POST['tchp_difficulty']));
        }
        if (isset($_POST['tchp_solder_alloy'])) {
            $raw_alloy = sanitize_text_field(wp_unslash((string) $_POST['tchp_solder_alloy']));
            if ($raw_alloy === 'none' || $raw_alloy === '') {
                delete_post_meta($post_id, 'tchp_solder_alloy');
            } else {
                $norm = tchp_normalize_solder_alloy($raw_alloy);
                if ($norm !== '') {
                    update_post_meta($post_id, 'tchp_solder_alloy', $norm);
                }
            }
        }
        $temp_applicable = !empty($_POST['tchp_temp_applicable']);
        if ($temp_applicable) {
            if (isset($_POST['tchp_temp_kind'])) {
                update_post_meta($post_id, 'tchp_temp_kind', sanitize_key($_POST['tchp_temp_kind']));
            }
            if (isset($_POST['tchp_temp_range'])) {
                update_post_meta($post_id, 'tchp_temp_range', sanitize_text_field($_POST['tchp_temp_range']));
            }
            if (isset($_POST['tchp_temp_peak'])) {
                update_post_meta($post_id, 'tchp_temp_peak', sanitize_text_field($_POST['tchp_temp_peak']));
            }
        } else {
            delete_post_meta($post_id, 'tchp_temp_kind');
            delete_post_meta($post_id, 'tchp_temp_range');
            delete_post_meta($post_id, 'tchp_temp_peak');
        }
        if (isset($_POST['tchp_standard'])) {
            update_post_meta($post_id, 'tchp_standard', sanitize_text_field($_POST['tchp_standard']));
        }
        if (isset($_POST['tchp_standard_class'])) {
            update_post_meta($post_id, 'tchp_standard_class', sanitize_text_field($_POST['tchp_standard_class']));
        }
        if (isset($_POST['tchp_standard_description'])) {
            update_post_meta($post_id, 'tchp_standard_description', sanitize_text_field($_POST['tchp_standard_description']));
        }

        // Инструменты: если переданы — санитизируем, если нет — сохраняем пустой массив (намеренно очищены!)
        $tools = isset($_POST['tchp_tools']) ? tchp_sanitize_tools_meta($_POST['tchp_tools']) : [];
        update_post_meta($post_id, 'tchp_tools', $tools);

        // FAQ
        $faq = isset($_POST['tchp_faq']) ? tchp_sanitize_faq_meta($_POST['tchp_faq']) : [];
        update_post_meta($post_id, 'tchp_faq_items', $faq);

        // Источники
        $sources = isset($_POST['tchp_sources']) ? tchp_sanitize_sources_meta($_POST['tchp_sources']) : [];
        update_post_meta($post_id, 'tchp_sources', $sources);
    }

    // Сохранение редакционной проверки (только при наличии прав)
    if (isset($_POST['tchp_editorial_nonce']) && wp_verify_nonce($_POST['tchp_editorial_nonce'], 'tchp_save_editorial_box')) {
        if (tchp_can_user_review_post(get_current_user_id(), $post_id)) {
            // Случай 1: Явное подтверждение проверки кнопкой
            if (!empty($_POST['tchp_action_verify_now'])) {
                $expected_hash = isset($_POST['tchp_expected_hash']) ? sanitize_text_field($_POST['tchp_expected_hash']) : '';
                $current_hash  = tchp_calculate_article_hash($post_id);

                if (!empty($expected_hash) && $expected_hash === $current_hash) {
                    update_post_meta($post_id, 'tchp_review_status', 'verified');
                    update_post_meta($post_id, 'tchp_reviewer_id', get_current_user_id());
                    update_post_meta($post_id, 'tchp_reviewed_at', current_time('c'));
                    delete_post_meta($post_id, 'tchp_review_outdated');
                    update_post_meta($post_id, 'tchp_reviewed_content_hash', $current_hash);
                } else {
                    // Контент изменился или не сохранен перед подтверждением — отправляем на ревизию
                    update_post_meta($post_id, 'tchp_review_status', 'in_review');
                    update_post_meta($post_id, 'tchp_review_outdated', '1');
                }
            } else {
                // Случай 2: Обычное сохранение — обновляем только не-verified статусы
                $req_status = isset($_POST['tchp_review_status']) ? sanitize_key($_POST['tchp_review_status']) : '';
                if ($req_status === 'unreviewed' || $req_status === 'in_review') {
                    update_post_meta($post_id, 'tchp_review_status', $req_status);
                }
            }
        }
    }
});

/**
 * 11. UX паспорта статьи: автоподстановка температур по сплаву,
 * скрытие температурных полей для «не применимо» и колонка GEO в списке записей.
 */
add_action('admin_enqueue_scripts', function ($hook) {
    if (!in_array($hook, ['post.php', 'post-new.php'], true)) {
        return;
    }
    $screen = function_exists('get_current_screen') ? get_current_screen() : null;
    if (!$screen || $screen->post_type !== 'post') {
        return;
    }
    wp_register_script('tchp-geo-admin', '', [], TCHP_CONTENT_VERSION, true);
    wp_enqueue_script('tchp-geo-admin');

    $presets = [];
    $reg_path = function_exists('get_template_directory') ? get_template_directory() . '/data/materials-registry.php' : '';
    if ($reg_path !== '' && is_readable($reg_path)) {
        $MATERIALS_REGISTRY = null;
        require $reg_path;
        if (!empty($MATERIALS_REGISTRY['solders']) && is_array($MATERIALS_REGISTRY['solders'])) {
            foreach ($MATERIALS_REGISTRY['solders'] as $sid => $s) {
                if (isset($s['t_work_min'], $s['t_work_max'])) {
                    $presets[$sid] = [
                        'range' => $s['t_work_min'] . '–' . $s['t_work_max'] . ' °C',
                        'peak'  => '',
                    ];
                }
            }
        }
    }
    if (empty($presets)) {
        $presets = [
            'pos61'     => ['range' => '240–320 °C', 'peak' => ''],
            'sn63pb37'  => ['range' => '240–315 °C', 'peak' => ''],
            'pos40'     => ['range' => '280–340 °C', 'peak' => ''],
            'sac305'    => ['range' => '310–350 °C', 'peak' => ''],
            'sac405'    => ['range' => '265–345 °C', 'peak' => ''],
            'sn42bi58'  => ['range' => '160–200 °C', 'peak' => ''],
            'snbiago'   => ['range' => '165–205 °C', 'peak' => ''],
            'roze'      => ['range' => '120–150 °C', 'peak' => ''],
            'vuda'      => ['range' => '85–110 °C',  'peak' => ''],
        ];
    }
    wp_add_inline_script('tchp-geo-admin', 'window.TCHP_GEO_PRESETS = ' . wp_json_encode($presets, JSON_UNESCAPED_UNICODE) . ';');

    $js = <<<'JS'
(function () {
  var D = window.TCHP_GEO_PRESETS || {};
  function init() {
    var alloy = document.getElementById('tchp_solder_alloy');
    var toggle = document.getElementById('tchp_temp_applicable');
    var fields = document.getElementById('tchp-temp-fields');
    var range = document.getElementById('tchp_temp_range');
    var peak = document.getElementById('tchp_temp_peak');
    if (!alloy || !toggle || !fields) { return false; }
    function visibility() { fields.style.display = toggle.checked ? 'contents' : 'none'; }
    function preset() {
      var p = D[alloy.value];
      if (!p) { return; }
      if (range && !range.value.trim()) { range.value = p.range || ''; }
      if (peak && !peak.value.trim()) { peak.value = p.peak || ''; }
    }
    toggle.addEventListener('change', function () { visibility(); if (toggle.checked) { preset(); } });
    alloy.addEventListener('change', function () {
      toggle.checked = (alloy.value !== 'none');
      visibility();
      if (toggle.checked) { preset(); }
    });
    visibility();
    if (toggle.checked) { preset(); }
    return true;
  }
  function boot() {
    if (init()) { return; }
    var tries = 0;
    var timer = setInterval(function () {
      if (init() || ++tries > 20) { clearInterval(timer); }
    }, 250);
  }
  if (document.readyState !== 'loading') { boot(); } else { document.addEventListener('DOMContentLoaded', boot); }
})();
JS;
    wp_add_inline_script('tchp-geo-admin', $js);
});

add_filter('manage_post_posts_columns', function ($columns) {
    $new = [];
    foreach ($columns as $key => $label) {
        $new[$key] = $label;
        if ($key === 'title') {
            $new['tchp_geo'] = 'GEO';
        }
    }
    return $new;
});

add_action('manage_post_posts_custom_column', function ($column, $post_id) {
    if ($column !== 'tchp_geo') {
        return;
    }
    $score = 0;
    $missing = [];
    $alloy = trim((string) get_post_meta($post_id, 'tchp_solder_alloy', true));
    if ($alloy !== '') { $score++; } else { $missing[] = 'припой'; }
    if (trim((string) get_post_meta($post_id, 'tchp_temp_range', true)) !== ''
        || trim((string) get_post_meta($post_id, 'tchp_temp_peak', true)) !== '') {
        $score++;
    } else { $missing[] = 'температуры'; }
    if (trim((string) get_post_meta($post_id, 'tchp_standard', true)) !== '') { $score++; } else { $missing[] = 'стандарт'; }
    $sources = function_exists('tchp_get_article_sources') ? tchp_get_article_sources($post_id) : [];
    if (!empty($sources)) {
        $score++;
        if (count($sources) < 2) {
            $missing[] = 'источники (рекомендуется ≥2)';
        }
    } else {
        $missing[] = 'источники (≥2)';
    }

    $faq = function_exists('tchp_get_article_faq') ? tchp_get_article_faq($post_id) : [];
    if (!empty($faq)) {
        $score++;
        if (count($faq) < 4) {
            $missing[] = 'FAQ (рекомендуется 4–6)';
        }
    } else {
        $missing[] = 'FAQ (4–6)';
    }

    $editorial = function_exists('tchp_get_editorial_data') ? tchp_get_editorial_data($post_id) : null;
    if (!empty($editorial['is_verified'])) { $score++; } else { $missing[] = 'ОТК'; }
    $color = $score >= 6 ? '#137333' : ($score >= 3 ? '#b06000' : '#d93025');
    $title = empty($missing) ? 'Все GEO-поля заполнены' : 'Не заполнено: ' . implode(', ', $missing);
    printf(
        '<span style="display:inline-block;min-width:32px;text-align:center;padding:2px 6px;border-radius:10px;background:%s;color:#fff;font-weight:600;" title="%s">%d/6</span>',
        esc_attr($color),
        esc_attr($title),
        (int) $score
    );
}, 10, 2);

/**
 * 12. Модульная сборка статей: шорткоды Снюси, конструктор в админке и динамические блоки
 */

if (!function_exists('tchp_sc_esc_html')) {
    function tchp_sc_esc_html($text) {
        if (function_exists('esc_html')) {
            return esc_html((string) $text);
        }
        return htmlspecialchars((string) $text, ENT_QUOTES, 'UTF-8');
    }
}

if (!function_exists('tchp_sc_esc_attr')) {
    function tchp_sc_esc_attr($text) {
        if (function_exists('esc_attr')) {
            return esc_attr((string) $text);
        }
        return htmlspecialchars((string) $text, ENT_QUOTES, 'UTF-8');
    }
}

if (!function_exists('tchp_sc_atts')) {
    function tchp_sc_atts(array $pairs, $atts, string $shortcode = ''): array {
        $atts = is_array($atts) ? $atts : [];
        if (function_exists('shortcode_atts')) {
            return shortcode_atts($pairs, $atts, $shortcode);
        }
        $out = [];
        foreach ($pairs as $name => $default) {
            $out[$name] = array_key_exists($name, $atts) ? $atts[$name] : $default;
        }
        return $out;
    }
}

if (!function_exists('tchp_sc_bool')) {
    function tchp_sc_bool($val, bool $default = false): bool {
        if (is_bool($val)) {
            return $val;
        }
        $norm = strtolower(trim((string) $val));
        if ($norm === '') {
            return $default;
        }
        if (in_array($norm, ['1', 'true', 'yes', 'on', 'да', 'verified'], true)) {
            return true;
        }
        if (in_array($norm, ['0', 'false', 'no', 'off', 'нет'], true)) {
            return false;
        }
        return $default;
    }
}

if (!function_exists('tchp_sc_strip_wpautop_shortcodes')) {
    function tchp_sc_strip_wpautop_shortcodes($html = ''): string {
        $html = trim((string) $html);
        if ($html === '') {
            return '';
        }
        if (function_exists('shortcode_unautop')) {
            $html = (string) shortcode_unautop($html);
        }

        $any_sc   = '(?<!\[)\[\/?tchp_[a-z0-9_]+(?:[^\]"\']|"[^"]*"|\'[^\']*\')*\]';
        $block_sc = '(?<!\[)\[\/?(?:tchp_zine_card|tchp_section_frame|tchp_step_split|tchp_checklist|tchp_tech_table|tchp_postit|tchp_result_strip|tchp_margin_note|tchp_pcb_connector|tchp_compare|tchp_safety_warning|tchp_passport)(?=[\s\]])(?:[^\]"\']|"[^"]*"|\'[^\']*\')*\]';

        // 1. Сначала убираем <br /> непосредственно до и после [tchp_*] / [/tchp_*]
        $html = (string) preg_replace('#(?:<br\s*/?>\s*)+(' . $any_sc . ')#i', '$1', $html);
        $html = (string) preg_replace('#(' . $any_sc . ')(?:\s*<br\s*/?>)+#i', '$1', $html);

        // 2. Снимаем <p>...</p>, оборачивающие одиночный тег [tchp_*] или [/tchp_*]
        $html = (string) preg_replace('#<p(?:\s+[^>]*)?>\s*(' . $any_sc . ')\s*</p>#i', '$1', $html);

        // 3. Снимаем <p> перед открывающим/закрывающим блочным шорткодом и </p> после него
        $html = (string) preg_replace('#<p(?:\s+[^>]*)?>\s*(' . $block_sc . ')#i', '$1', $html);
        $html = (string) preg_replace('#(' . $block_sc . ')\s*</p>#i', '$1', $html);

        // 4. Чистим осиротевшие и пустые <p>
        $html = (string) preg_replace('#^\s*</p>#i', '', $html);
        $html = (string) preg_replace('#<p(?:\s+[^>]*)?>\s*$#i', '', $html);
        $html = (string) preg_replace('#<p(?:\s+[^>]*)?>\s*</p>#i', '', $html);

        return trim($html);
    }
}

if (!function_exists('tchp_sc_clean_rendered_blocks')) {
    function tchp_sc_clean_rendered_blocks($html = ''): string {
        $html = (string) $html;
        if ($html === '') {
            return '';
        }
        $block_open = '<(?:section\b[^>]*\bclass\s*=\s*["\'][^"\']*\b(?:zine-card|section-frame)\b|aside\b[^>]*\bclass\s*=\s*["\'][^"\']*\bpostit-note\b|ul\b[^>]*\bclass\s*=\s*["\'][^"\']*\bchecklist\b|table\b[^>]*\bclass\s*=\s*["\'][^"\']*\btech-table\b|div\b[^>]*\bclass\s*=\s*["\'][^"\']*\b(?:section-frame|step-split|tech-table-wrap|result-strip|grid-2|pcb-connector|margin-note|callout-safety|tchp-checklist-block)\b)';

        $html = (string) preg_replace('#<p(?:\s+[^>]*)?>\s*(?=' . $block_open . ')#i', '', $html);
        $html = (string) preg_replace('#(?:<br\s*/?>\s*)+(?=' . $block_open . ')#i', '', $html);
        $html = (string) preg_replace('#(?<=</section>|</aside>|</ul>|</table>|</div>)\s*</p>#i', '', $html);
        $html = (string) preg_replace('#<p(?:\s+[^>]*)?>\s*</p>#i', '', $html);
        $html = (string) preg_replace('#^\s*</p>#i', '', $html);
        $html = (string) preg_replace('#<p(?:\s+[^>]*)?>\s*$#i', '', $html);

        return trim($html);
    }
}

if (!function_exists('tchp_sc_decode_entities')) {
    function tchp_sc_decode_entities(string $text): string {
        $normalized = (string) preg_replace_callback('/&#x([0-9a-f]+);?/i', static function ($m) {
            $cp = intval($m[1], 16);
            if ($cp <= 0 || $cp > 0x10FFFF) {
                return '';
            }
            return html_entity_decode('&#' . $cp . ';', ENT_QUOTES | ENT_HTML5, 'UTF-8');
        }, $text);
        $normalized = (string) preg_replace_callback('/&#([0-9]+);?/', static function ($m) {
            $cp = (int) $m[1];
            if ($cp <= 0 || $cp > 0x10FFFF) {
                return '';
            }
            return html_entity_decode('&#' . $cp . ';', ENT_QUOTES | ENT_HTML5, 'UTF-8');
        }, $normalized);
        return html_entity_decode($normalized, ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }
}

if (!function_exists('tchp_sc_has_unsafe_url_scheme')) {
    function tchp_sc_has_unsafe_url_scheme(string $url): bool {
        $decoded = tchp_sc_decode_entities($url);
        $compact = strtolower((string) preg_replace('/[\x00-\x20\x7F]+/', '', $decoded));
        if ($compact === '') {
            return false;
        }
        if (strpos($compact, '//') === 0) {
            return true;
        }
        if (preg_match('/^(?:javascript|vbscript|data|file|livescript|mocha):/i', $compact)) {
            return true;
        }
        return false;
    }
}

if (!function_exists('tchp_sc_esc_url')) {
    function tchp_sc_esc_url(string $url): string {
        $url = trim((string) preg_replace('/[\x00-\x1F\x7F]+/', '', $url));
        if ($url === '' || tchp_sc_has_unsafe_url_scheme($url)) {
            return '';
        }
        if (function_exists('esc_url')) {
            $escaped = (string) esc_url($url);
            if ($escaped === '' || tchp_sc_has_unsafe_url_scheme($escaped)) {
                return '';
            }
            return $escaped;
        }
        return htmlspecialchars($url, ENT_QUOTES, 'UTF-8');
    }
}

if (!function_exists('tchp_sc_sanitize_link_url')) {
    function tchp_sc_sanitize_link_url($raw): string {
        $url = trim((string) preg_replace('/[\x00-\x1F\x7F]+/', '', (string) $raw));
        if ($url === '' || tchp_sc_has_unsafe_url_scheme($url)) {
            return '';
        }
        if ($url[0] === '#') {
            $frag = preg_replace('/[^a-zA-Z0-9_\-:]/', '', substr($url, 1));
            if ($frag === '' || strtolower($frag) === 'article-faq') {
                return '';
            }
            return tchp_sc_esc_url('#' . $frag);
        }
        if ($url[0] === '/') {
            if (strpos($url, '//') === 0 || strpos($url, '..') !== false) {
                return '';
            }
            return tchp_sc_esc_url($url);
        }
        if (preg_match('#^https?://#i', $url)) {
            return tchp_sc_esc_url($url);
        }
        return '';
    }
}

if (!function_exists('tchp_sc_resolve_mascot_url')) {
    function tchp_sc_resolve_mascot_url($raw): string {
        $src = trim((string) preg_replace('/[\x00-\x1F\x7F]+/', '', (string) $raw));
        if ($src === '' || tchp_sc_has_unsafe_url_scheme($src)) {
            return '';
        }

        $base = function_exists('get_template_directory_uri')
            ? rtrim((string) get_template_directory_uri(), '/')
            : (function_exists('get_stylesheet_directory_uri') ? rtrim((string) get_stylesheet_directory_uri(), '/') : '');
        $mascot_prefix = ($base !== '' ? $base : '') . '/assets/img/mascot/';

        $allowed_mascots = [
            '1' => '1.webp', '1.webp' => '1.webp',
            '2' => '2.webp', '2.webp' => '2.webp',
            '3' => '3.webp', '3.webp' => '3.webp',
            '4' => '4.webp', '4.webp' => '4.webp',
            '5' => '5.webp', '5.webp' => '5.webp',
            '6' => '6.webp', '6.webp' => '6.webp',
            '7' => '7.webp', '7.webp' => '7.webp',
            '8' => '8.webp', '8.webp' => '8.webp',
            '9' => '9.webp', '9.webp' => '9.webp',
            '10' => '10.webp', '10.webp' => '10.webp',
            '1-anim' => '1-anim.webp', '1-anim.webp' => '1-anim.webp',
            '2-anim' => '2-anim.webp', '2-anim.webp' => '2-anim.webp',
            '3-anim' => '3-anim.webp', '3-anim.webp' => '3-anim.webp',
            '4-anim' => '4-anim.webp', '4-anim.webp' => '4-anim.webp',
            '5-anim' => '5-anim.webp', '5-anim.webp' => '5-anim.webp',
            '6-anim' => '6-anim.webp', '6-anim.webp' => '6-anim.webp',
            '8-anim' => '8-anim.webp', '8-anim.webp' => '8-anim.webp',
            'sleep-anim' => 'sleep-anim.webp', 'sleep-anim.webp' => 'sleep-anim.webp',
            'shock-anim' => 'shock-anim.webp', 'shock-anim.webp' => 'shock-anim.webp',
        ];

        $lower = strtolower(ltrim($src, '/'));
        if (isset($allowed_mascots[$lower])) {
            return tchp_sc_esc_url($mascot_prefix . $allowed_mascots[$lower]);
        }

        if ($src[0] === '/') {
            if (strpos($src, '//') === 0 || strpos($src, '..') !== false) {
                return '';
            }
            if (strpos($src, '/assets/') === 0) {
                return tchp_sc_esc_url(($base !== '' ? $base : '') . $src);
            }
            if (strpos($src, '/wp-content/') === 0) {
                return tchp_sc_esc_url($src);
            }
            return '';
        }

        if (preg_match('#^https?://#i', $src)) {
            return tchp_sc_esc_url($src);
        }

        return '';
    }
}

if (!function_exists('tchp_sc_sanitize_tag_attributes')) {
    function tchp_sc_sanitize_tag_attributes(string $attr_str): string {
        $len        = strlen($attr_str);
        $pos        = 0;
        $attrs_out  = [];
        $self_close = false;
        $uri_attrs  = [
            'href'       => true,
            'src'        => true,
            'action'     => true,
            'formaction' => true,
            'poster'     => true,
            'data'       => true,
            'xlink:href' => true,
            'background' => true,
            'dynsrc'     => true,
            'lowsrc'     => true,
        ];

        while ($pos < $len) {
            while ($pos < $len && (ctype_space($attr_str[$pos]) || $attr_str[$pos] === '/')) {
                if ($attr_str[$pos] === '/' && trim(substr($attr_str, $pos + 1)) === '') {
                    $self_close = true;
                }
                $pos++;
            }
            if ($pos >= $len) {
                break;
            }

            $name_start = $pos;
            while ($pos < $len && preg_match('/[a-zA-Z0-9_:\-]/', $attr_str[$pos])) {
                $pos++;
            }
            if ($pos === $name_start) {
                $pos++;
                continue;
            }
            $name = strtolower(substr($attr_str, $name_start, $pos - $name_start));

            $ws_pos = $pos;
            while ($ws_pos < $len && ctype_space($attr_str[$ws_pos])) {
                $ws_pos++;
            }

            $has_value = false;
            $val       = '';
            if ($ws_pos < $len && $attr_str[$ws_pos] === '=') {
                $has_value = true;
                $pos       = $ws_pos + 1;
                while ($pos < $len && ctype_space($attr_str[$pos])) {
                    $pos++;
                }
                if ($pos < $len && ($attr_str[$pos] === '"' || $attr_str[$pos] === "'")) {
                    $quote     = $attr_str[$pos];
                    $pos++;
                    $val_start = $pos;
                    while ($pos < $len && $attr_str[$pos] !== $quote) {
                        $pos++;
                    }
                    $val = substr($attr_str, $val_start, $pos - $val_start);
                    if ($pos < $len && $attr_str[$pos] === $quote) {
                        $pos++;
                    }
                } else {
                    $val_start = $pos;
                    while ($pos < $len && !ctype_space($attr_str[$pos])) {
                        if ($attr_str[$pos] === '/') {
                            $rest = substr($attr_str, $pos + 1);
                            if ($rest === '' || preg_match('/^(?:on[a-z0-9_-]+|srcdoc)\s*(?:=|$)/i', $rest)) {
                                break;
                            }
                        }
                        $pos++;
                    }
                    $val = substr($attr_str, $val_start, $pos - $val_start);
                }
            } else {
                $pos = $ws_pos;
            }

            // Удаляем любые обработчики событий (on*=) и srcdoc независимо от разделителя
            if (strpos($name, 'on') === 0 && preg_match('/^on[a-z0-9_-]+$/', $name)) {
                continue;
            }
            if ($name === 'srcdoc') {
                continue;
            }

            if ($name === 'style' && $has_value) {
                $decoded_style = tchp_sc_decode_entities($val);
                $decoded_css   = (string) preg_replace_callback(
                    '/\\\\(?:([0-9a-fA-F]{1,6})\s?|([^\r\n\f]))/',
                    static function (array $m): string {
                        if ($m[1] !== '') {
                            $cp = intval($m[1], 16);
                            if ($cp <= 0 || $cp > 0x10FFFF) {
                                return '';
                            }
                            return html_entity_decode('&#' . $cp . ';', ENT_QUOTES | ENT_HTML5, 'UTF-8');
                        }
                        return $m[2] ?? '';
                    },
                    $decoded_style
                );
                $compact_style = strtolower((string) preg_replace('/[\x00-\x20\x7F]+|\/\*.*?\*\//s', '', $decoded_css));
                if (preg_match('/expression\s*\(|javascript:|vbscript:|data:|-moz-binding|behavior:|@import/', $compact_style)) {
                    continue;
                }
            }

            if ($has_value && isset($uri_attrs[$name])) {
                if (tchp_sc_has_unsafe_url_scheme($val)) {
                    $safe_val    = ($name === 'href' || $name === 'xlink:href') ? '#' : '';
                    $attrs_out[] = $name . '="' . $safe_val . '"';
                    continue;
                }
            }

            if ($has_value) {
                $clean_val   = (string) preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', '', $val);
                $clean_val   = str_replace('"', '&quot;', $clean_val);
                $attrs_out[] = $name . '="' . $clean_val . '"';
            } else {
                $attrs_out[] = $name;
            }
        }

        $out = empty($attrs_out) ? '' : (' ' . implode(' ', $attrs_out));
        if ($self_close) {
            $out .= ' /';
        }
        return $out;
    }
}

if (!function_exists('tchp_sc_kses_post')) {
    function tchp_sc_kses_post(string $html): string {
        if ($html === '') {
            return '';
        }
        $clean = function_exists('wp_kses_post') ? (string) wp_kses_post($html) : $html;

        // Безусловная очистка опасных тегов (с содержимым для исполняемых/встраиваемых элементов)
        // и применение единого белого списка тегов как в WP, так и в Mock-WP
        $paired_danger = '#<(script|style|iframe|object|embed|applet|svg|math|noscript|template|xmp|noembed)(?=[\s/>])(?:[^>"\']|"[^"]*"|\'[^\']*\')*>.*?</\1\s*>#is';
        for ($i = 0; $i < 5; $i++) {
            $next = preg_replace($paired_danger, '', $clean);
            if ($next === null || $next === $clean) {
                break;
            }
            $clean = $next;
        }
        $single_danger = '#</?(?:script|style|iframe|object|embed|applet|svg|math|noscript|template|xmp|noembed|form|input|textarea|button|select|option|optgroup|fieldset|label|meta|link|base|frame|frameset)(?=[\s/>])(?:[^>"\']|"[^"]*"|\'[^\']*\')*>#is';
        $clean = (string) preg_replace($single_danger, '', $clean);

        $allowed_tags = '<p><br><strong><b><em><i><u><s><code><pre><ul><ol><li><h2><h3><h4><h5><h6><blockquote><a><img><figure><figcaption><table><thead><tbody><tfoot><tr><th><td><caption><div><span><aside><section><hr><sup><sub><small><mark><del><ins>';
        $clean = strip_tags($clean, $allowed_tags);

        // Убираем атрибуты у закрывающих тегов
        $clean = (string) preg_replace('#</([a-zA-Z][a-zA-Z0-9]*)\b[^>]*>#', '</$1>', $clean);

        // Тегово-атрибутная очистка on*=, srcdoc и декодированных URI-схем
        $sanitized = preg_replace_callback(
            '#<([a-zA-Z][a-zA-Z0-9]*)(?=[\s/>])((?:[^>"\']|"[^"]*"|\'[^\']*\')*)>#',
            static function ($m) {
                $tag = strtolower($m[1]);
                $attrs = tchp_sc_sanitize_tag_attributes($m[2]);
                return '<' . $tag . $attrs . '>';
            },
            $clean
        );

        return $sanitized !== null ? $sanitized : $clean;
    }
}

if (!function_exists('tchp_sc_do_shortcode')) {
    function tchp_sc_do_shortcode(string $content): string {
        if ($content === '') {
            return '';
        }
        if (function_exists('do_shortcode')) {
            return (string) do_shortcode($content);
        }
        return $content;
    }
}

if (!function_exists('tchp_sc_inner_html')) {
    function tchp_sc_inner_html($content): string {
        $raw = tchp_sc_strip_wpautop_shortcodes((string) $content);
        if ($raw === '') {
            return '';
        }
        // Сначала санитизируем ненадёжный HTML автора, затем раскрываем вложенные шорткоды
        $safe     = tchp_sc_kses_post($raw);
        $rendered = tchp_sc_do_shortcode($safe);
        $rendered = tchp_sc_strip_wpautop_shortcodes($rendered);
        return tchp_sc_clean_rendered_blocks($rendered);
    }
}

if (!function_exists('tchp_sc_sanitize_id')) {
    function tchp_sc_sanitize_id($raw_id): string {
        $raw = trim((string) $raw_id);
        if ($raw === '') {
            return '';
        }
        $slug = function_exists('sanitize_title') ? (string) sanitize_title($raw) : strtolower($raw);
        $slug = strtolower((string) preg_replace('/[^a-z0-9_-]/', '', $slug));
        $slug = trim($slug, '-_');
        if ($slug === '') {
            return '';
        }
        if (!preg_match('/^[a-z]/', $slug)) {
            $slug = 'tchp-mod-' . $slug;
        }
        $reserved = [
            'top'                    => true,
            'main-content'           => true,
            'article-faq'            => true,
            'reading-progress'       => true,
            'reading-progress-bar'   => true,
            'copy-article-link-btn'  => true,
            'mobile-menu'            => true,
            'theme-toggle'           => true,
            'table-of-contents'      => true,
            'sec-tools'              => true,
            'sec-faq'                => true,
            'sec-sources'            => true,
            'sec-calc'               => true,
            'btnworkbenchmode'       => true,
            'express-workbench-card' => true,
            'articles'               => true,
            'calculators'            => true,
            'search-modal-trigger'   => true,
            'header-drawer-trigger'  => true,
            'search-modal'           => true,
            'lab-drawer-backdrop'    => true,
            'cookie-consent-banner'  => true,
            'scroll-to-menu-btn'     => true,
            'temp'                   => true,
            'iron'                   => true,
            'checklist'              => true,
            'defect'                 => true,
            'calculator'             => true,
            'flux-selector'          => true,
            'solder-consumption'     => true,
            'table'                  => true,
            'solder-table'           => true,
        ];
        if (isset($reserved[$slug]) || strpos($slug, 'exp-') === 0) {
            return '';
        }
        return $slug;
    }
}

if (!function_exists('tchp_sc_filter_classes')) {
    function tchp_sc_filter_classes($raw_class, array $allowed_map): string {
        $tokens = preg_split('/\s+/', trim((string) $raw_class), -1, PREG_SPLIT_NO_EMPTY);
        if (!is_array($tokens)) {
            return '';
        }
        $out = [];
        foreach ($tokens as $tok) {
            $key = strtolower($tok);
            if (isset($allowed_map[$key]) && $allowed_map[$key] !== '') {
                $out[$allowed_map[$key]] = true;
            }
        }
        return implode(' ', array_keys($out));
    }
}

if (!function_exists('tchp_sc_resolve_post_id')) {
    function tchp_sc_resolve_post_id(array $atts): int {
        $pid = isset($atts['post_id']) ? (int) $atts['post_id'] : 0;
        if ($pid > 0) {
            return $pid;
        }
        if (function_exists('get_the_ID')) {
            $the_id = (int) get_the_ID();
            if ($the_id > 0) {
                return $the_id;
            }
        }
        if (function_exists('get_queried_object_id')) {
            $q_id = (int) get_queried_object_id();
            if ($q_id > 0) {
                return $q_id;
            }
        }
        global $post;
        if (is_object($post) && isset($post->ID) && (int) $post->ID > 0) {
            return (int) $post->ID;
        }
        return 0;
    }
}

if (!function_exists('tchp_sc_alloy_label')) {
    function tchp_sc_alloy_label(string $alloy): string {
        $map = [
            'pos61'     => 'ПОС-61',
            'sn63pb37'  => 'Sn63Pb37',
            'pos40'     => 'ПОС-40',
            'sac305'    => 'SAC305',
            'sac405'    => 'SAC405',
            'sn42bi58'  => 'Sn42Bi58',
            'snbiago'   => 'SnBiAg',
            'roze'      => 'Сплав Розе',
            'vuda'      => 'Сплав Вуда',
            'universal' => 'Универсальный регламент',
        ];
        $norm = function_exists('tchp_normalize_solder_alloy') ? tchp_normalize_solder_alloy($alloy) : strtolower(trim($alloy));
        if ($norm !== '' && isset($map[$norm])) {
            return $map[$norm];
        }
        return trim($alloy);
    }
}

/**
 * 12.1. [tchp_zine_card]
 */
function tchp_shortcode_zine_card($atts = [], $content = null): string {
    $a = tchp_sc_atts([
        'title'     => '',
        'code'      => '',
        'otk'       => '',
        'otk_label' => 'ОТК',
        'variant'   => '',
        'class'     => '',
        'id'        => '',
        'heading'   => 'h2',
    ], $atts, 'tchp_zine_card');

    $id        = tchp_sc_sanitize_id($a['id']);
    $title     = trim((string) $a['title']);
    $code      = trim((string) $a['code']);
    $otk       = tchp_sc_bool($a['otk']);
    $otk_label = trim((string) $a['otk_label']) !== '' ? trim((string) $a['otk_label']) : 'ОТК';

    $variant_map = [
        ''           => '',
        'default'    => '',
        'hero'       => 'hero',
        'step'       => 'step-split',
        'step-split' => 'step-split',
        'temp'       => 'temp-grid',
        'temp-grid'  => 'temp-grid',
    ];
    $vkey     = strtolower(trim((string) $a['variant']));
    $body_mod = $variant_map[$vkey] ?? '';

    $extra_cls = tchp_sc_filter_classes($a['class'], [
        'compact'            => 'zine-card--compact',
        'zine-card--compact' => 'zine-card--compact',
        'no-print'           => 'no-print',
    ]);

    $heading_tag = strtolower(trim((string) $a['heading'])) === 'span' ? 'span' : 'h2';
    $id_attr     = $id !== '' ? ' id="' . tchp_sc_esc_attr($id) . '"' : '';
    $title_id    = $id !== '' ? $id . '-title' : '';
    $aria_attr   = ($title !== '' && $heading_tag === 'h2' && $title_id !== '')
        ? ' aria-labelledby="' . tchp_sc_esc_attr($title_id) . '"'
        : '';

    $html = '<section class="zine-card' . ($extra_cls !== '' ? ' ' . tchp_sc_esc_attr($extra_cls) : '') . '"' . $id_attr . $aria_attr . '>';

    if ($title !== '' || $code !== '') {
        $html .= '<div class="zine-card__bar">';
        if ($title !== '') {
            if ($heading_tag === 'span') {
                $html .= '<span><span class="portal-dot" aria-hidden="true"></span>' . tchp_sc_esc_html($title) . '</span>';
            } else {
                $h_id = $title_id !== '' ? ' id="' . tchp_sc_esc_attr($title_id) . '"' : '';
                $html .= '<h2' . $h_id . '><span class="portal-dot" aria-hidden="true"></span>' . tchp_sc_esc_html($title) . '</h2>';
            }
            if ($code !== '') {
                $html .= '<span>' . tchp_sc_esc_html($code) . '</span>';
            }
        } else {
            $html .= '<span><span class="portal-dot" aria-hidden="true"></span>' . tchp_sc_esc_html($code) . '</span>';
        }
        $html .= '</div>';
    }

    $html .= '<div class="zine-card__body' . ($body_mod !== '' ? ' ' . tchp_sc_esc_attr($body_mod) : '') . '">';
    if ($otk) {
        $html .= '<span class="otk-stamp" aria-label="Штамп ОТК">' . tchp_sc_esc_html($otk_label) . '</span>';
    }
    $html .= tchp_sc_inner_html($content);
    $html .= '</div></section>';

    return $html;
}

/**
 * 12.2. [tchp_section_frame]
 */
function tchp_shortcode_section_frame($atts = [], $content = null): string {
    $a = tchp_sc_atts([
        'title'   => '',
        'tab'     => '',
        'variant' => '',
        'id'      => '',
        'heading' => 'h2',
    ], $atts, 'tchp_section_frame');

    $id      = tchp_sc_sanitize_id($a['id']);
    $tab     = trim((string) $a['tab']) !== '' ? trim((string) $a['tab']) : trim((string) $a['title']);
    $vkey    = strtolower(trim((string) $a['variant']));
    $allowed = ['calc', 'articles', 'defect', 'norm'];
    $variant = in_array($vkey, $allowed, true) ? $vkey : '';

    $heading_tag = strtolower(trim((string) $a['heading'])) === 'div' ? 'div' : 'h2';
    $id_attr     = $id !== '' ? ' id="' . tchp_sc_esc_attr($id) . '"' : '';
    $title_id    = $id !== '' ? $id . '-title' : '';
    $aria_attr   = ($tab !== '' && $heading_tag === 'h2' && $title_id !== '')
        ? ' aria-labelledby="' . tchp_sc_esc_attr($title_id) . '"'
        : '';

    $tab_cls = 'section-tab' . ($variant !== '' ? ' section-tab--' . $variant : '');
    $box_cls = 'section-box' . ($variant !== '' ? ' section-box--' . $variant : '');

    $html = '<section class="section-frame"' . $id_attr . $aria_attr . '>';
    if ($tab !== '') {
        if ($heading_tag === 'div') {
            $html .= '<div class="' . tchp_sc_esc_attr($tab_cls) . '">' . tchp_sc_esc_html($tab) . '</div>';
        } else {
            $h_id = $title_id !== '' ? ' id="' . tchp_sc_esc_attr($title_id) . '"' : '';
            $html .= '<h2' . $h_id . ' class="' . tchp_sc_esc_attr($tab_cls) . '">' . tchp_sc_esc_html($tab) . '</h2>';
        }
    }
    $html .= '<div class="' . tchp_sc_esc_attr($box_cls) . '">' . tchp_sc_inner_html($content) . '</div>';
    $html .= '</section>';

    return $html;
}

/**
 * 12.3. [tchp_step_split]
 */
function tchp_shortcode_step_split($atts = [], $content = null): string {
    $a = tchp_sc_atts([
        'step'           => '',
        'title'          => '',
        'code'           => '',
        'image'          => '',
        'image_alt'      => '',
        'anim_image'     => '',
        'bubble'         => '',
        'media_position' => 'left',
        'compact'        => '',
        'id'             => '',
    ], $atts, 'tchp_step_split');

    $id       = tchp_sc_sanitize_id($a['id']);
    $step     = trim((string) $a['step']);
    $title    = trim((string) $a['title']);
    $code     = trim((string) $a['code']);
    $bubble   = trim((string) $a['bubble']);
    $img_url  = tchp_sc_resolve_mascot_url($a['image']);
    $anim_url = tchp_sc_resolve_mascot_url($a['anim_image']);
    $compact  = tchp_sc_bool($a['compact']);
    $pos      = strtolower(trim((string) $a['media_position'])) === 'right' ? 'right' : 'left';
    $alt      = trim((string) $a['image_alt']) !== ''
        ? trim((string) $a['image_alt'])
        : ($title !== '' ? $title : 'Снюся — иллюстрация шага');

    $visual_html = '';
    if ($img_url !== '' || $bubble !== '') {
        $visual_html .= '<div class="hero-visual' . ($compact ? ' hero-visual--compact' : '') . '">';
        if ($bubble !== '') {
            $visual_html .= '<div class="speech-bubble">' . tchp_sc_esc_html($bubble) . '</div>';
        }
        if ($img_url !== '') {
            if ($anim_url !== '') {
                $visual_html .= '<img src="' . $img_url . '" data-static="' . $img_url . '" data-gif="' . $anim_url . '" tabindex="0" alt="' . tchp_sc_esc_attr($alt) . '" class="snyusya-blend snyusya-hover-gif" />';
            } else {
                $visual_html .= '<img src="' . $img_url . '" alt="' . tchp_sc_esc_attr($alt) . '" class="snyusya-blend" />';
            }
        }
        $visual_html .= '</div>';
    }

    $body_html = '<div>' . tchp_sc_inner_html($content) . '</div>';
    $cols_html = $pos === 'right' ? ($body_html . $visual_html) : ($visual_html . $body_html);

    $bar_title = trim(($step !== '' ? $step . '. ' : '') . $title);
    if ($bar_title !== '') {
        $id_attr   = $id !== '' ? ' id="' . tchp_sc_esc_attr($id) . '"' : '';
        $title_id  = $id !== '' ? $id . '-title' : '';
        $h_id      = $title_id !== '' ? ' id="' . tchp_sc_esc_attr($title_id) . '"' : '';
        $aria_attr = $title_id !== '' ? ' aria-labelledby="' . tchp_sc_esc_attr($title_id) . '"' : '';

        $html  = '<section class="zine-card"' . $id_attr . $aria_attr . '>';
        $html .= '<div class="zine-card__bar">';
        $html .= '<h2' . $h_id . '><span class="portal-dot" aria-hidden="true"></span>' . tchp_sc_esc_html($bar_title) . '</h2>';
        if ($code !== '') {
            $html .= '<span>' . tchp_sc_esc_html($code) . '</span>';
        }
        $html .= '</div>';
        $html .= '<div class="zine-card__body step-split">' . $cols_html . '</div>';
        $html .= '</section>';
        return $html;
    }

    $id_attr = $id !== '' ? ' id="' . tchp_sc_esc_attr($id) . '"' : '';
    return '<div class="step-split"' . $id_attr . '>' . $cols_html . '</div>';
}

/**
 * 12.4. [tchp_checklist]
 */
function tchp_shortcode_checklist($atts = [], $content = null): string {
    $a = tchp_sc_atts([
        'title'   => '',
        'items'   => '',
        'compact' => '',
    ], $atts, 'tchp_checklist');

    $title   = trim((string) $a['title']);
    $compact = tchp_sc_bool($a['compact']);
    $ul_cls  = 'checklist' . ($compact ? ' checklist--compact' : '');
    $lis     = '';

    if (trim((string) $a['items']) !== '') {
        $parts = preg_split('/\r?\n|\|/', (string) $a['items']);
        if (is_array($parts)) {
            foreach ($parts as $part) {
                $item = trim($part);
                if ($item !== '') {
                    $lis .= '<li>' . tchp_sc_esc_html($item) . '</li>';
                }
            }
        }
    } elseif (trim((string) $content) !== '') {
        $inner = tchp_sc_inner_html($content);
        if (preg_match_all('/<li\b[^>]*>(.*?)<\/li>/is', $inner, $matches) && !empty($matches[1])) {
            foreach ($matches[1] as $li_html) {
                $li_clean = trim((string) $li_html);
                if ($li_clean !== '') {
                    $lis .= '<li>' . $li_clean . '</li>';
                }
            }
        } else {
            $plain = function_exists('wp_strip_all_tags') ? wp_strip_all_tags($inner) : strip_tags($inner);
            $parts = preg_split('/\r?\n|\|/', (string) $plain);
            if (is_array($parts)) {
                foreach ($parts as $part) {
                    $item = trim($part);
                    if ($item !== '') {
                        $lis .= '<li>' . tchp_sc_esc_html($item) . '</li>';
                    }
                }
            }
        }
    }

    $html = '';
    if ($title !== '') {
        $html .= '<div class="tchp-checklist-block">';
        $html .= '<div class="postit-note__title">' . tchp_sc_esc_html($title) . '</div>';
    }
    $html .= '<ul class="' . tchp_sc_esc_attr($ul_cls) . '">' . $lis . '</ul>';
    if ($title !== '') {
        $html .= '</div>';
    }
    return $html;
}

/**
 * 12.5. [tchp_tech_table]
 */
function tchp_shortcode_tech_table($atts = [], $content = null): string {
    $a = tchp_sc_atts([
        'caption' => '',
        'headers' => '',
        'rows'    => '',
        'id'      => '',
    ], $atts, 'tchp_tech_table');

    $id      = tchp_sc_sanitize_id($a['id']);
    $caption = trim((string) $a['caption']);
    $id_attr = $id !== '' ? ' id="' . tchp_sc_esc_attr($id) . '"' : '';

    $raw_content = tchp_sc_strip_wpautop_shortcodes((string) $content);
    if ($raw_content !== '' && stripos($raw_content, '<table') !== false) {
        $safe_table = tchp_sc_clean_rendered_blocks(tchp_sc_kses_post($raw_content));
        if (preg_match('/<table\b([^>]*)>/i', $safe_table, $m)) {
            $attrs = $m[1];
            if (preg_match('/\bclass\s*=\s*(["\'])([^"\']*)\1/i', $attrs, $cm)) {
                if (stripos($cm[2], 'tech-table') === false) {
                    $new_attrs  = str_replace($cm[0], 'class="' . tchp_sc_esc_attr(trim($cm[2] . ' tech-table')) . '"', $attrs);
                    $safe_table = (string) preg_replace_callback(
                        '/<table\b[^>]*>/i',
                        static function () use ($new_attrs): string {
                            return '<table' . $new_attrs . '>';
                        },
                        $safe_table,
                        1
                    );
                }
            } else {
                $safe_table = (string) preg_replace_callback(
                    '/<table\b([^>]*)>/i',
                    static function (array $tm): string {
                        return '<table' . $tm[1] . ' class="tech-table">';
                    },
                    $safe_table,
                    1
                );
            }
        }
        if ($caption !== '' && stripos((string) $safe_table, '<caption') === false) {
            $caption_html = '<caption>' . tchp_sc_esc_html($caption) . '</caption>';
            $safe_table   = (string) preg_replace_callback(
                '/<table\b[^>]*>/i',
                static function (array $tm) use ($caption_html): string {
                    return $tm[0] . $caption_html;
                },
                (string) $safe_table,
                1
            );
        }
        if (preg_match('/<div\b[^>]*\bclass\s*=\s*["\'][^"\']*\btech-table-wrap\b/i', (string) $safe_table)) {
            return (string) $safe_table;
        }
        return '<div class="tech-table-wrap"' . $id_attr . '>' . $safe_table . '</div>';
    }

    $headers = [];
    if (trim((string) $a['headers']) !== '') {
        $sep = strpos((string) $a['headers'], '|') !== false ? '|' : ',';
        foreach (explode($sep, (string) $a['headers']) as $h) {
            $h = trim($h);
            if ($h !== '') {
                $headers[] = $h;
            }
        }
    }

    $rows_source = trim((string) $a['rows']) !== '' ? (string) $a['rows'] : $raw_content;
    $rows        = [];
    if ($rows_source !== '') {
        $plain = function_exists('wp_strip_all_tags') ? wp_strip_all_tags($rows_source) : strip_tags($rows_source);
        $lines = preg_split('/\r?\n|;;|;/', (string) $plain);
        if (is_array($lines)) {
            foreach ($lines as $line) {
                $line = trim($line);
                if ($line === '') {
                    continue;
                }
                $cells = array_map('trim', explode('|', $line));
                if (!empty($cells)) {
                    $rows[] = $cells;
                }
            }
        }
    }

    $html  = '<div class="tech-table-wrap"' . $id_attr . '><table class="tech-table">';
    if ($caption !== '') {
        $html .= '<caption>' . tchp_sc_esc_html($caption) . '</caption>';
    }
    if (!empty($headers)) {
        $html .= '<thead><tr>';
        foreach ($headers as $h) {
            $html .= '<th scope="col">' . tchp_sc_esc_html($h) . '</th>';
        }
        $html .= '</tr></thead>';
    }
    $html .= '<tbody>';
    foreach ($rows as $row) {
        $html .= '<tr>';
        foreach ($row as $cell) {
            $is_mono = stripos($cell, 'mono:') === 0;
            $val     = $is_mono ? trim(substr($cell, 5)) : $cell;
            $cls     = $is_mono ? ' class="mono"' : '';
            $html   .= '<td' . $cls . '>' . tchp_sc_esc_html($val) . '</td>';
        }
        $html .= '</tr>';
    }
    $html .= '</tbody></table></div>';

    return $html;
}

/**
 * 12.6. [tchp_postit]
 */
function tchp_shortcode_postit($atts = [], $content = null): string {
    $a = tchp_sc_atts([
        'title' => '',
        'tone'  => 'default',
        'label' => '',
    ], $atts, 'tchp_postit');

    $title = trim((string) $a['title']);
    $tone_map = [
        ''        => '',
        'default' => '',
        'yellow'  => 'postit-yellow',
        'amber'   => 'postit-yellow',
        'mint'    => 'postit-mint',
        'norm'    => 'postit-mint',
        'peach'   => 'postit-peach',
        'pink'    => 'postit-peach',
    ];
    $tkey     = strtolower(trim((string) $a['tone']));
    $tone_cls = $tone_map[$tkey] ?? '';
    $aria     = trim((string) $a['label']) !== '' ? trim((string) $a['label']) : ($title !== '' ? $title : 'Заметка на стикере');

    $html = '<aside class="postit-note' . ($tone_cls !== '' ? ' ' . tchp_sc_esc_attr($tone_cls) : '') . '" aria-label="' . tchp_sc_esc_attr($aria) . '">';
    if ($title !== '') {
        $html .= '<div class="postit-note__title">' . tchp_sc_esc_html($title) . '</div>';
    }
    $html .= tchp_sc_inner_html($content);
    $html .= '</aside>';

    return $html;
}

/**
 * 12.7. [tchp_result_strip]
 */
function tchp_shortcode_result_strip($atts = [], $content = null): string {
    $a = tchp_sc_atts([
        'title'       => '',
        'mascot'      => '',
        'mascot_alt'  => '',
        'anim_mascot' => '',
        'cta_text'    => '',
        'cta_url'     => '',
        'breakout'    => '',
    ], $atts, 'tchp_result_strip');

    $title      = trim((string) $a['title']);
    $mascot_url = tchp_sc_resolve_mascot_url($a['mascot']);
    $anim_url   = tchp_sc_resolve_mascot_url($a['anim_mascot']);
    $is_mascot_cutout = $mascot_url !== '' && stripos($mascot_url, '/assets/img/mascot/') !== false;
    $breakout   = $is_mascot_cutout && (trim((string) $a['breakout']) !== '' ? tchp_sc_bool($a['breakout']) : true);
    $cta_text   = trim((string) $a['cta_text']);
    $cta_url    = tchp_sc_sanitize_link_url($a['cta_url']);
    $alt        = trim((string) $a['mascot_alt']) !== '' ? trim((string) $a['mascot_alt']) : 'Снюся';

    $cls = 'result-strip' . ($breakout ? ' result-strip--breakout' : '');
    $html = '<div class="' . tchp_sc_esc_attr($cls) . '"><div>';
    if ($title !== '') {
        $html .= '<div>' . tchp_sc_esc_html($title) . '</div>';
    }
    $inner = tchp_sc_inner_html($content);
    if ($inner !== '') {
        $html .= '<div>' . $inner . '</div>';
    }
    if ($cta_text !== '' && $cta_url !== '') {
        $html .= '<div class="result-strip__cta"><a href="' . $cta_url . '" class="btn btn-primary snyusya-btn">' . tchp_sc_esc_html($cta_text) . '</a></div>';
    }
    $html .= '</div>';

    if ($mascot_url !== '') {
        $kind_attr = $is_mascot_cutout ? ' data-img-kind="mascot"' : ' data-img-kind="contained"';
        $img_cls   = $is_mascot_cutout ? 'result-strip__mascot' : 'article-card__img article-card__img--contained article-card__img--photo';
        if ($is_mascot_cutout && $anim_url !== '') {
            $html .= '<img src="' . $mascot_url . '" data-static="' . $mascot_url . '" data-gif="' . $anim_url . '"' . $kind_attr . ' tabindex="0" alt="' . tchp_sc_esc_attr($alt) . '" class="' . $img_cls . ' snyusya-hover-gif" />';
        } else {
            $html .= '<img src="' . $mascot_url . '"' . $kind_attr . ' alt="' . tchp_sc_esc_attr($alt) . '" class="' . $img_cls . ($is_mascot_cutout ? ' snyusya-blend' : '') . '" />';
        }
    }
    $html .= '</div>';

    return $html;
}

/**
 * 12.8. [tchp_margin_note]
 */
function tchp_shortcode_margin_note($atts = [], $content = null): string {
    $a = tchp_sc_atts([
        'tilt' => 'right',
        'low'  => '',
    ], $atts, 'tchp_margin_note');

    $tilt_key = strtolower(trim((string) $a['tilt']));
    $tilt_cls = ($tilt_key === 'left' || $tilt_key === 'tilt-left') ? ' margin-note--tilt-left' : '';
    $low_cls  = tchp_sc_bool($a['low']) ? ' margin-note--low' : '';

    return '<div class="margin-note' . $tilt_cls . $low_cls . '">' . tchp_sc_inner_html($content) . '</div>';
}

/**
 * 12.9. [tchp_pcb_connector]
 */
function tchp_shortcode_pcb_connector($atts = []): string {
    $a = tchp_sc_atts([
        'lines' => '3',
        'buses' => '2',
    ], $atts, 'tchp_pcb_connector');

    $lines = max(1, min(6, (int) $a['lines']));
    $buses = max(1, min(4, (int) $a['buses']));

    $spans = str_repeat('<span></span>', $lines);
    $bus   = '<div class="pcb-bus">' . $spans . '</div>';
    return '<div class="pcb-connector" aria-hidden="true">' . str_repeat($bus, $buses) . '</div>';
}

/**
 * 12.10. [tchp_compare]
 */
function tchp_shortcode_compare($atts = [], $content = null): string {
    $a = tchp_sc_atts([
        'defect_title'  => 'Ошибки (Брак)',
        'norm_title'    => 'Приёмка (Норма)',
        'defect'        => '',
        'norm'          => '',
        'defect_image'  => '',
        'defect_bubble' => '',
        'norm_image'    => '',
        'norm_bubble'   => '',
        'id'            => '',
    ], $atts, 'tchp_compare');

    $id           = tchp_sc_sanitize_id($a['id']);
    $defect_title = trim((string) $a['defect_title']) !== '' ? trim((string) $a['defect_title']) : 'Ошибки (Брак)';
    $norm_title   = trim((string) $a['norm_title']) !== '' ? trim((string) $a['norm_title']) : 'Приёмка (Норма)';

    $defect_raw = (string) $a['defect'];
    $norm_raw   = (string) $a['norm'];
    if ($defect_raw === '' && $norm_raw === '' && trim((string) $content) !== '') {
        $parts      = explode('||', (string) $content, 2);
        $defect_raw = $parts[0] ?? '';
        $norm_raw   = $parts[1] ?? '';
    }

    $render_side = static function (string $body_raw, string $img_arg, string $bubble_arg, string $fallback_alt): string {
        $out = tchp_sc_inner_html($body_raw);
        $img = tchp_sc_resolve_mascot_url($img_arg);
        $bub = trim($bubble_arg);
        if ($img !== '' || $bub !== '') {
            $out .= '<div class="hero-visual hero-visual--spaced hero-visual--compact">';
            if ($bub !== '') {
                $out .= '<div class="speech-bubble">' . tchp_sc_esc_html($bub) . '</div>';
            }
            if ($img !== '') {
                $out .= '<img src="' . $img . '" alt="' . tchp_sc_esc_attr($fallback_alt) . '" class="snyusya-blend" />';
            }
            $out .= '</div>';
        }
        return $out;
    };

    $id_attr = $id !== '' ? ' id="' . tchp_sc_esc_attr($id) . '"' : '';
    $html  = '<div class="grid-2"' . $id_attr . '>';
    $html .= '<section class="section-frame"><h2 class="section-tab section-tab--defect">' . tchp_sc_esc_html($defect_title) . '</h2><div class="section-box section-box--defect">' . $render_side($defect_raw, (string) $a['defect_image'], (string) $a['defect_bubble'], $defect_title) . '</div></section>';
    $html .= '<section class="section-frame"><h2 class="section-tab section-tab--norm">' . tchp_sc_esc_html($norm_title) . '</h2><div class="section-box section-box--norm">' . $render_side($norm_raw, (string) $a['norm_image'], (string) $a['norm_bubble'], $norm_title) . '</div></section>';
    $html .= '</div>';

    return $html;
}

/**
 * 12.11. [tchp_safety_warning]
 */
function tchp_shortcode_safety_warning($atts = [], $content = null): string {
    $a = tchp_sc_atts([
        'title' => 'Техника безопасности',
        'level' => 'warning',
    ], $atts, 'tchp_safety_warning');

    $title   = trim((string) $a['title']) !== '' ? trim((string) $a['title']) : 'Техника безопасности';
    $lkey    = strtolower(trim((string) $a['level']));
    $allowed = ['warning', 'danger', 'high-voltage', 'caution'];
    $level   = in_array($lkey, $allowed, true) ? $lkey : 'warning';
    $role    = in_array($level, ['danger', 'high-voltage'], true) ? 'alert' : 'note';

    $html  = '<div class="callout-safety callout-safety--' . tchp_sc_esc_attr($level) . '" role="' . tchp_sc_esc_attr($role) . '">';
    $html .= '<p><strong>' . tchp_sc_esc_html($title) . ':</strong></p>';
    $html .= tchp_sc_inner_html($content);
    $html .= '</div>';

    return $html;
}

/**
 * 12.12. [tchp_passport]
 */
function tchp_shortcode_passport($atts = [], $content = null): string {
    $a = tchp_sc_atts([
        'post_id'        => 0,
        'title'          => 'ПАСПОРТ ТЕХПРОЦЕССА',
        'show_tools'     => '1',
        'show_editorial' => '1',
    ], $atts, 'tchp_passport');

    $pid            = tchp_sc_resolve_post_id($a);
    $title          = trim((string) $a['title']) !== '' ? trim((string) $a['title']) : 'ПАСПОРТ ТЕХПРОЦЕССА';
    $show_tools     = tchp_sc_bool($a['show_tools'], true);
    $show_editorial = tchp_sc_bool($a['show_editorial'], true);

    if ($pid <= 0 || !get_post($pid)) {
        return '<section class="zine-card"><div class="zine-card__bar"><span><span class="portal-dot" aria-hidden="true"></span>' . tchp_sc_esc_html($title) . '</span></div><div class="zine-card__body"><p>Паспорт техпроцесса будет отображён после привязки к статье.</p></div></section>';
    }

    $alloy_raw = (string) get_post_meta($pid, 'tchp_solder_alloy', true);
    $alloy_lbl = $alloy_raw !== '' ? tchp_sc_alloy_label($alloy_raw) : 'Универсальный';
    $t_kind    = (string) get_post_meta($pid, 'tchp_temp_kind', true);
    $t_range   = trim((string) get_post_meta($pid, 'tchp_temp_range', true));
    $t_peak    = trim((string) get_post_meta($pid, 'tchp_temp_peak', true));
    $diff      = trim((string) get_post_meta($pid, 'tchp_difficulty', true)) ?: 'Инженер';
    $read_time = (int) get_post_meta($pid, 'tchp_reading_time', true);
    $standard  = trim((string) get_post_meta($pid, 'tchp_standard', true));
    $std_class = trim((string) get_post_meta($pid, 'tchp_standard_class', true));

    $kind_labels = [
        'joint_temperature' => 'Соединение',
        'station_setpoint'  => 'Станция',
        'reflow_profile'    => 'Профиль',
    ];
    $temp_text = $t_range !== '' ? $t_range : 'По регламенту';
    if ($t_peak !== '') {
        $temp_text .= ' (пик ' . $t_peak . ')';
    }
    if ($t_kind !== '' && isset($kind_labels[$t_kind]) && $t_range !== '') {
        $temp_text = $kind_labels[$t_kind] . ': ' . $temp_text;
    }

    $diff_text = $diff . ($read_time > 0 ? ' · ' . $read_time . ' мин' : '');
    $std_text  = $standard !== '' ? trim($standard . ($std_class !== '' ? ' · ' . $std_class : '')) : 'Внутренний регламент';

    $editorial = function_exists('tchp_get_editorial_data') ? tchp_get_editorial_data($pid) : ['is_verified' => false, 'is_outdated' => false];
    $tools     = ($show_tools && function_exists('tchp_get_article_tools')) ? tchp_get_article_tools($pid) : [];

    $html  = '<section class="zine-card">';
    $html .= '<div class="zine-card__bar"><h2><span class="portal-dot" aria-hidden="true"></span>' . tchp_sc_esc_html($title) . '</h2><span>' . tchp_sc_esc_html($std_text) . '</span></div>';
    $html .= '<div class="zine-card__body">';
    if ($show_editorial && !empty($editorial['is_verified'])) {
        $html .= '<span class="otk-stamp" aria-label="Утверждено ОТК">ОТК</span>';
    }
    $html .= '<div class="quick-spec-passport">';
    $html .= '<div class="passport-col"><span class="passport-label">Сплав / Режим</span><span class="passport-value">' . tchp_sc_esc_html($alloy_lbl) . '</span></div>';
    $html .= '<div class="passport-col"><span class="passport-label">Температура</span><span class="passport-value">' . tchp_sc_esc_html($temp_text) . '</span></div>';
    $html .= '<div class="passport-col"><span class="passport-label">Уровень / Время</span><span class="passport-value">' . tchp_sc_esc_html($diff_text) . '</span></div>';
    $html .= '<div class="passport-col"><span class="passport-label">Стандарт / ОТК</span><span class="passport-value">' . tchp_sc_esc_html($std_text) . (!empty($editorial['is_verified']) ? ' · ОТК пройден' : (!empty($editorial['is_outdated']) ? ' · На ревизии' : '')) . '</span></div>';
    $html .= '</div>';

    if (!empty($tools)) {
        $html .= '<ul class="bullet-list">';
        foreach ($tools as $tool) {
            $t_name = trim((string) ($tool['name'] ?? ''));
            if ($t_name === '') {
                continue;
            }
            $t_model   = trim((string) ($tool['model'] ?? ''));
            $t_purpose = trim((string) ($tool['purpose'] ?? ''));
            $line      = $t_name . ($t_model !== '' ? ' (' . $t_model . ')' : '') . ($t_purpose !== '' ? ' — ' . $t_purpose : '');
            $html     .= '<li>' . tchp_sc_esc_html($line) . '</li>';
        }
        $html .= '</ul>';
    }

    $extra = tchp_sc_inner_html($content);
    if ($extra !== '') {
        $html .= $extra;
    }

    $html .= '</div></section>';

    return $html;
}

/**
 * 12.13. [tchp_otk_stamp]
 */
function tchp_shortcode_otk_stamp($atts = []): string {
    $a = tchp_sc_atts([
        'post_id'   => 0,
        'label'     => 'ОТК',
        'show_meta' => '0',
        'strict'    => '0',
        'inline'    => '0',
    ], $atts, 'tchp_otk_stamp');

    $pid       = tchp_sc_resolve_post_id($a);
    $label     = trim((string) $a['label']) !== '' ? trim((string) $a['label']) : 'ОТК';
    $show_meta = tchp_sc_bool($a['show_meta']);
    $strict    = tchp_sc_bool($a['strict']);
    $inline    = tchp_sc_bool($a['inline']);

    $editorial = ($pid > 0 && function_exists('tchp_get_editorial_data'))
        ? tchp_get_editorial_data($pid)
        : ['is_verified' => false, 'is_outdated' => false, 'reviewer_name' => '', 'reviewed_at' => ''];

    if (!empty($editorial['is_verified'])) {
        $cls   = 'otk-stamp otk-stamp--verified' . ($inline ? ' otk-stamp--inline' : '');
        $style = $inline ? ' style="position:static;display:inline-flex;vertical-align:middle;"' : '';
        $html  = '<span class="' . tchp_sc_esc_attr($cls) . '"' . $style . ' aria-label="Утверждено ОТК">' . tchp_sc_esc_html($label) . '</span>';

        if ($show_meta) {
            $meta_parts = [];
            if (!empty($editorial['reviewer_name'])) {
                $meta_parts[] = (string) $editorial['reviewer_name'];
            }
            if (!empty($editorial['reviewed_at'])) {
                $ts = strtotime((string) $editorial['reviewed_at']);
                if ($ts) {
                    $meta_parts[] = function_exists('date_i18n') ? (string) date_i18n('d.m.Y', $ts) : date('d.m.Y', $ts);
                }
            }
            if (!empty($meta_parts)) {
                $html .= ' <span class="scale-badge">' . tchp_sc_esc_html(implode(' · ', $meta_parts)) . '</span>';
            }
        }
        return $html;
    }

    if ($strict) {
        return '';
    }

    if (!empty($editorial['is_outdated'])) {
        return '<span class="scale-badge otk-stamp--outdated">На ревизии</span>';
    }

    return '<span class="scale-badge otk-stamp--pending">Ожидает ОТК</span>';
}

/**
 * Адаптеры динамических блоков Gutenberg (tchp/passport и tchp/otk-stamp)
 */
function tchp_block_render_passport($attributes = []): string {
    return tchp_shortcode_passport(is_array($attributes) ? $attributes : []);
}

function tchp_block_render_otk_stamp($attributes = []): string {
    return tchp_shortcode_otk_stamp(is_array($attributes) ? $attributes : []);
}

/**
 * Регистрация шорткодов и опциональных блоков на хуке init (с защитой function_exists)
 */
add_action('init', function () {
    if (function_exists('add_shortcode')) {
        add_shortcode('tchp_zine_card', 'tchp_shortcode_zine_card');
        add_shortcode('tchp_section_frame', 'tchp_shortcode_section_frame');
        add_shortcode('tchp_step_split', 'tchp_shortcode_step_split');
        add_shortcode('tchp_checklist', 'tchp_shortcode_checklist');
        add_shortcode('tchp_tech_table', 'tchp_shortcode_tech_table');
        add_shortcode('tchp_postit', 'tchp_shortcode_postit');
        add_shortcode('tchp_result_strip', 'tchp_shortcode_result_strip');
        add_shortcode('tchp_margin_note', 'tchp_shortcode_margin_note');
        add_shortcode('tchp_pcb_connector', 'tchp_shortcode_pcb_connector');
        add_shortcode('tchp_compare', 'tchp_shortcode_compare');
        add_shortcode('tchp_safety_warning', 'tchp_shortcode_safety_warning');
        add_shortcode('tchp_passport', 'tchp_shortcode_passport');
        add_shortcode('tchp_otk_stamp', 'tchp_shortcode_otk_stamp');
    }

    if (function_exists('register_block_type')) {
        register_block_type('tchp/passport', [
            'api_version'     => 2,
            'attributes'      => [
                'post_id'        => ['type' => 'integer', 'default' => 0],
                'title'          => ['type' => 'string', 'default' => 'ПАСПОРТ ТЕХПРОЦЕССА'],
                'show_tools'     => ['type' => 'boolean', 'default' => true],
                'show_editorial' => ['type' => 'boolean', 'default' => true],
            ],
            'render_callback' => 'tchp_block_render_passport',
        ]);

        register_block_type('tchp/otk-stamp', [
            'api_version'     => 2,
            'attributes'      => [
                'post_id'   => ['type' => 'integer', 'default' => 0],
                'label'     => ['type' => 'string', 'default' => 'ОТК'],
                'show_meta' => ['type' => 'boolean', 'default' => false],
                'strict'    => ['type' => 'boolean', 'default' => false],
                'inline'    => ['type' => 'boolean', 'default' => true],
            ],
            'render_callback' => 'tchp_block_render_otk_stamp',
        ]);
    }
});

if (function_exists('add_filter')) {
    add_filter('the_content', 'tchp_sc_strip_wpautop_shortcodes', 10);
    add_filter('the_content', 'tchp_sc_clean_rendered_blocks', 12);
}

/**
 * 12.14. Метабокс-помощник автора «Конструктор модулей статьи (Шорткоды Снюси)»
 */
add_action('add_meta_boxes', function () {
    if (!function_exists('add_meta_box')) {
        return;
    }
    add_meta_box(
        'tchp_modular_assembly_box',
        'Конструктор модулей статьи (Шорткоды Снюси)',
        'tchp_render_modular_assembly_box',
        'post',
        'side',
        'default'
    );
});

function tchp_render_modular_assembly_box($post) {
    $snippets = [
        'tchp_zine_card'      => "[tchp_zine_card title=\"Заголовок блока\" code=\"MOD-01\"]\nТекст модуля\n[/tchp_zine_card]",
        'tchp_section_frame'  => "[tchp_section_frame title=\"Раздел регламента\" variant=\"calc\"]\nСодержимое папки\n[/tchp_section_frame]",
        'tchp_step_split'     => "[tchp_step_split step=\"01\" title=\"Подготовка платы\" image=\"3\" anim_image=\"3-anim\" bubble=\"Очки и вытяжка!\"]\n[tchp_checklist items=\"Очистить площадки|Проверить температуру\"]\n[/tchp_step_split]",
        'tchp_checklist'      => "[tchp_checklist title=\"Контроль перед стартом\" items=\"Проверить жало|Нанести флюс|Зафиксировать плату\"]",
        'tchp_tech_table'     => "[tchp_tech_table caption=\"Режимы пайки\" headers=\"Сплав|Температура|Пик\"]\nmono:ПОС-61|240–320 °C|320 °C\nmono:SAC305|310–350 °C|350 °C\n[/tchp_tech_table]",
        'tchp_postit'         => "[tchp_postit title=\"Памятка мастера\" tone=\"yellow\"]\nКороткое правило для рабочего места.\n[/tchp_postit]",
        'tchp_result_strip'   => "[tchp_result_strip title=\"Итог операции\" mascot=\"1\" anim_mascot=\"1-anim\" cta_text=\"Калькулятор\" cta_url=\"/interactive.php\"]\nСоединение блестящее, без перемычек.\n[/tchp_result_strip]",
        'tchp_margin_note'    => "[tchp_margin_note tilt=\"left\"]Не путай ПОС-61 и SAC305![/tchp_margin_note]",
        'tchp_pcb_connector'  => "[tchp_pcb_connector lines=\"3\"]",
        'tchp_compare'        => "[tchp_compare defect_title=\"Брак\" norm_title=\"Норма\" defect=\"Холодная пайка, матовая бугристая капля.\" norm=\"Вогнутая блестящая галтель по кругу.\"]",
        'tchp_safety_warning' => "[tchp_safety_warning title=\"Техника безопасности\" level=\"warning\"]\nРаботайте в защитных очках и с вытяжкой.\n[/tchp_safety_warning]",
        'tchp_passport'       => "[tchp_passport title=\"ПАСПОРТ ТЕХПРОЦЕССА\"]",
        'tchp_otk_stamp'      => "[tchp_otk_stamp label=\"ОТК\" show_meta=\"1\" inline=\"1\"]",
    ];
    ?>
    <div id="tchp-modular-assembly" style="font-size:12px;line-height:1.4;">
      <p class="description" style="margin:0 0 8px;">Нажмите на модуль, чтобы вставить блок шорткода в редактор и скопировать шаблон в буфер обмена.</p>
      <div style="display:flex;flex-wrap:wrap;gap:6px;">
        <?php foreach ($snippets as $tag => $snippet): ?>
          <button type="button" class="button button-small tchp-sc-insert-btn" data-tag="<?= tchp_sc_esc_attr($tag) ?>" data-snippet="<?= tchp_sc_esc_attr($snippet) ?>">
            [<?= tchp_sc_esc_html($tag) ?>]
          </button>
        <?php endforeach; ?>
      </div>
      <p id="tchp-sc-copy-status" role="status" aria-live="polite" style="margin:8px 0 0;font-weight:600;color:#137333;"></p>
    </div>
    <script>
    (function () {
      var box = document.getElementById('tchp-modular-assembly');
      if (!box) { return; }
      var statusEl = document.getElementById('tchp-sc-copy-status');
      box.addEventListener('click', function (e) {
        var btn = e.target.closest ? e.target.closest('.tchp-sc-insert-btn') : null;
        if (!btn) { return; }
        var snippet = btn.getAttribute('data-snippet') || '';
        var tag = btn.getAttribute('data-tag') || '';
        var inserted = false;

        if (window.wp && window.wp.data && window.wp.blocks && typeof window.wp.blocks.createBlock === 'function') {
          try {
            var block = window.wp.blocks.createBlock('core/shortcode', { text: snippet });
            window.wp.data.dispatch('core/block-editor').insertBlocks(block);
            inserted = true;
          } catch (err) {
            inserted = false;
          }
        }

        if (!inserted) {
          var ta = document.getElementById('content');
          if (ta) {
            var start = typeof ta.selectionStart === 'number' ? ta.selectionStart : ta.value.length;
            var end = typeof ta.selectionEnd === 'number' ? ta.selectionEnd : ta.value.length;
            ta.value = ta.value.slice(0, start) + '\n' + snippet + '\n' + ta.value.slice(end);
            inserted = true;
          }
        }

        if (navigator.clipboard && typeof navigator.clipboard.writeText === 'function') {
          navigator.clipboard.writeText(snippet).catch(function () {});
        }

        if (statusEl) {
          statusEl.textContent = inserted
            ? 'Модуль [' + tag + '] вставлен в статью и скопирован.'
            : 'Шаблон [' + tag + '] скопирован в буфер обмена.';
        }
      });
    })();
    </script>
    <?php
}

