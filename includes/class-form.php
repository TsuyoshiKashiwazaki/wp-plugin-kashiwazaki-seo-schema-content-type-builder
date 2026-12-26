<?php
/**
 * 設定画面から送られてきた内容を整える
 *
 * 保存するときと、保存する前に出力を確かめるときの両方で使う。
 */
if (!defined('ABSPATH')) {
    exit;
}

class KSSCTB_Form {
    const NONCE_ACTION = 'kssctb_settings';

    /** 保存できないので取った文字 */
    private static $lost = array();

    /**
     * 送られてきた設定。読み取れないときは null
     *
     * 使う前に、呼び出す側で権限と nonce を確かめる。
     */
    public static function get_payload() {
        $json = isset($_POST['payload']) && is_string($_POST['payload']) ? wp_unslash($_POST['payload']) : ''; // phpcs:ignore WordPress.Security -- 項目ごとに to_config() と to_persons() で整える
        $payload = json_decode($json, true);
        return is_array($payload) ? $payload : null;
    }

    /**
     * 設定を、保存や出力で使う形にする
     *
     * @param array $state 画面の設定
     * @param array $errors 直してほしい項目（項目の場所 => 文）
     */
    public static function to_config($state, &$errors) {
        $config = array('general' => array(), 'post_types' => array(), 'archive_types' => array(), 'common' => array(), 'types' => array());
        $types = KSSCTB_Fields::types();

        foreach (KSSCTB_Fields::general_fields() as $key => $field) {
            $value = self::get_in($state, array('general', $key), $field['default']);
            if ($field['format'] === 'choice') {
                $config['general'][$key] = in_array($value, $field['choices'], true) ? $value : $field['default'];
            } else {
                $config['general'][$key] = self::clean_shown($field, $value, 'general.' . $key, $config['general'], $errors);
                if ($config['general'][$key] === '') {
                    $config['general'][$key] = $field['default'];
                }
            }
        }

        foreach ((array) self::get_in($state, array('postTypes'), array()) as $name => $type) {
            $name = sanitize_key($name);
            if ($name !== '' && is_string($type) && isset($types[$type])) {
                $config['post_types'][$name] = $type;
            }
        }
        foreach ((array) self::get_in($state, array('archives'), array()) as $name) {
            $name = is_string($name) ? KSSCTB_Fields::clean_text($name) : '';
            if ($name !== '' && !in_array($name, $config['archive_types'], true)) {
                $config['archive_types'][] = $name;
            }
        }

        foreach (array_keys(KSSCTB_Fields::roles()) as $role) {
            $value = self::get_in($state, array('common', $role), array());
            $config['common'][$role] = self::to_role($role, $value, 'common.' . $role, $errors);
        }
        foreach (array_keys($types) as $type) {
            $found = array();
            $config['types'][$type] = self::to_type($type, self::get_in($state, array('types', $type), array()), $found);
            // 画面に出していない欄は、直してほしいとは言わない
            if (in_array($type, $config['post_types'], true)) {
                $errors += $found;
            } elseif ($type === 'webpage' && $config['archive_types']) {
                // 一覧ページだけに使っているときは、発行者だけを画面に出している
                foreach ($found as $path => $text) {
                    if (strpos($path, 'types.webpage.overrides.publisher.') === 0) {
                        $errors[$path] = $text;
                    }
                }
            }
        }

        return $config;
    }

    private static function to_type($type, $state, &$errors) {
        $item = array('values' => array(), 'overrides' => array());
        foreach (KSSCTB_Fields::type_fields($type) as $key => $field) {
            $value = self::get_in($state, array('values', $key), $field['default']);
            $item['values'][$key] = self::clean_shown($field, $value, 'types.' . $type . '.values.' . $key, $item['values'], $errors);
        }
        foreach (array_keys(KSSCTB_Fields::roles()) as $role) {
            $value = self::get_in($state, array('overrides', $role), null);
            if (is_array($value)) {
                $item['overrides'][$role] = self::to_role($role, $value, 'types.' . $type . '.overrides.' . $role, $errors);
            }
        }
        return $item;
    }

    /**
     * 著者・発行者・スポンサー
     */
    private static function to_role($role, $state, $path, &$errors) {
        $kinds = KSSCTB_Fields::role_kinds();
        $value = KSSCTB_Settings::empty_role();
        $kind = self::get_in($state, array('kind'), 'none');
        $value['kind'] = is_string($kind) && isset($kinds[$kind]) ? $kind : 'none';
        $value['user'] = absint(self::get_in($state, array('user'), 0));
        $value['contact'] = $role !== 'author' && self::get_in($state, array('contact'), false) === true;

        foreach (array('organization', 'corporation') as $set) {
            $found = array();
            foreach (KSSCTB_Fields::entity_fields() as $key => $field) {
                $field_path = $path . '.' . $set . '.' . $key;
                $value[$set][$key] = self::clean($field, self::get_in($state, array($set, $key), ''), $field_path, $found);
                if (!empty($field['required']) && $value[$set][$key] === '') {
                    $found[$field_path] = $field['label'] . 'を入れてください。出力しないときは、種類を「出力しない」にします。';
                }
            }
            // 選んでいない側に残っている内容は、直してほしいとは言わない
            if ($set === strtolower($value['kind'])) {
                $errors += $found;
            }
        }

        if ($value['kind'] === 'Person' && $value['user'] && !get_userdata($value['user'])) {
            $errors[$path . '.user'] = 'この人は、もう登録されていません。選び直してください。';
        } elseif ($value['kind'] === 'Person' && !$value['user'] && $role !== 'author') {
            $errors[$path . '.user'] = '人物を選んでください。出力しないときは、種類を「出力しない」にします。';
        }
        foreach (KSSCTB_Fields::person_fields() as $key => $field) {
            // 画面では直せない値なので、誤りがあってもそのまま残す
            $found = array();
            $text = empty($field['role_key']) ? '' : self::clean($field, self::get_in($state, array('person', $key), ''), $key, $found);
            if ($text !== '') {
                $value['person'][$key] = $text;
            }
        }
        return $value;
    }

    /**
     * 人物プロフィール（変えた人の分だけ送られてくる）
     */
    public static function to_persons($state, &$errors) {
        $persons = array();
        foreach ((array) self::get_in($state, array('persons'), array()) as $user_id => $values) {
            $user_id = absint($user_id);
            if (!$user_id || !is_array($values) || !get_userdata($user_id)) {
                continue;
            }
            if (!current_user_can('edit_user', $user_id)) {
                $errors['persons.' . $user_id] = 'この人の情報を変える権限がありません。';
                continue;
            }
            foreach (KSSCTB_Fields::person_fields() as $key => $field) {
                $path = 'persons.' . $user_id . '.' . $key;
                $persons[$user_id][$key] = self::clean($field, self::get_in($values, array($key), ''), $path, $errors);
            }
        }
        return $persons;
    }

    /**
     * ほかの欄をオンにしたときだけ画面に出る欄は、オフの間は直してほしいとは言わない
     */
    private static function clean_shown($field, $value, $path, $values, &$errors) {
        $found = array();
        $value = self::clean($field, $value, $path, $found);
        if (empty($field['depends']) || $values[$field['depends']]) {
            $errors += $found;
        }
        return $value;
    }

    private static function clean($field, $value, $path, &$errors) {
        $error = '';
        $value = KSSCTB_Fields::sanitize($field['format'], $value, $error);
        if (is_string($value) && $value !== '') {
            $value = self::to_storable($value, strpos($path, 'persons.') === 0, $error);
        }
        if ($error !== '') {
            $errors[$path] = $error;
        }
        return $value;
    }

    /**
     * データベースに保存できない文字を取り、その文字を知らせる
     *
     * 文字コードが utf8mb4 ではないデータベースには、絵文字と一部の漢字を保存できない。
     */
    private static function to_storable($value, $is_person, &$error) {
        global $wpdb;
        $stored = $is_person
            ? $wpdb->strip_invalid_text_for_column($wpdb->usermeta, 'meta_value', $value)
            : $wpdb->strip_invalid_text_for_column($wpdb->options, 'option_value', $value);
        if (!is_string($stored) || $stored === $value) {
            return $value;
        }
        $lost = array_unique(array_diff(self::split_chars($value), self::split_chars($stored)));
        self::$lost = array_unique(array_merge(self::$lost, $lost));
        if ($error === '') {
            $error = self::quote($lost) . 'は、このサイトのデータベースに保存できない文字です。取るか、ほかの文字に替えてください。';
        }
        return $stored;
    }

    /**
     * 画面に出していない欄から取った文字の知らせ（画面に出している欄にあるときは、保存を止めて直してもらう）
     */
    public static function get_lost_message() {
        return self::$lost ? 'いま画面に出していない欄の' . self::quote(self::$lost) . 'は、このサイトのデータベースに保存できない文字なので、取りました。' : '';
    }

    private static function quote($chars) {
        return '「' . implode('」「', array_slice($chars, 0, 3)) . '」';
    }

    private static function split_chars($text) {
        return (array) preg_split('//u', $text, -1, PREG_SPLIT_NO_EMPTY);
    }

    private static function get_in($array, $keys, $default) {
        foreach ($keys as $key) {
            if (!is_array($array) || !array_key_exists($key, $array)) {
                return $default;
            }
            $array = $array[$key];
        }
        return $array;
    }
}
