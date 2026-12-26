<?php
/**
 * 設定の読み込み・保存
 *
 * 画面・出力の側では、次の形にそろえた設定（config）を使う。
 *
 *   general        全体の設定
 *   post_types     投稿タイプ => 出力するタイプ
 *   archive_types  出力する一覧ページ
 *   common         著者・発行者・スポンサー（共通）
 *   types          タイプごとの項目（values）と、共通と別にした役割（overrides）
 *   is_old         1.0.3 までの画面で保存した設定か
 *   unmoved        1.0.3 までの画面で入れた情報を、まだ人物プロフィールへ移していない人
 *   idle           1.0.3 までの画面で「有効」をオフにしていたタイプに、選んであった投稿タイプと一覧ページ
 */
if (!defined('ABSPATH')) {
    exit;
}

class KSSCTB_Settings {
    const OPTION_NAME = 'kssctb_settings';
    const USER_META_PREFIX = 'kssctb_';
    // 1.0.3 までの著者の欄のうち、ページに出ていたもの
    const AUTHOR_ROLE_KEYS = array('profile_image', 'profile_url');

    // 保存の順番の記録の名前と、途中で止まった保存の記録を片付けるまでの秒数
    const TURN_NAME = 'kssctb_settings.lock';
    const TURN_LIMIT = 300;

    private static $instance = null;
    private $config = null;
    private $persons = array();
    private $turn = '';

    public static function get_instance() {
        if (null === self::$instance) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    private function __construct() {
    }

    /**
     * いまの設定
     */
    public function get_config() {
        if (null === $this->config) {
            $this->config = $this->read(get_option(self::OPTION_NAME, array()));
        }
        return $this->config;
    }

    /**
     * 保存せずに、この処理の間だけ使う設定を入れる（出力の確認用）
     */
    public function use_config($config, $persons = array()) {
        $this->persons = $persons + $this->get_selected_persons();
        $config['unmoved'] = $this->get_unmoved_users($config);
        $this->config = $config;
    }

    public function get_general($key) {
        $config = $this->get_config();
        return $config['general'][$key];
    }

    /**
     * このタイプで使う著者・発行者・スポンサー
     */
    public function get_role($type, $role) {
        $config = $this->get_config();
        return isset($config['types'][$type]['overrides'][$role])
            ? $config['types'][$type]['overrides'][$role]
            : $config['common'][$role];
    }

    /**
     * 1 つでも出力するページが選ばれているか
     */
    public static function has_targets($config) {
        return !empty($config['post_types']) || !empty($config['archive_types']);
    }

    /* ------------------------------------------------------------------
     * 読み込み
     * ---------------------------------------------------------------- */

    /**
     * 保存されている設定を、いつも同じ形にそろえる
     */
    public function read($stored) {
        $stored = is_array($stored) ? $stored : array();
        // 1.0.3 までは共通の設定が無く、タイプごとに同じ内容を入れていた
        $is_old = !isset($stored['common']) || !is_array($stored['common']);
        $rows = array();
        foreach (array_keys(KSSCTB_Fields::types()) as $type) {
            $rows[$type] = isset($stored[$type]) && is_array($stored[$type]) ? $stored[$type] : array();
            if ($is_old) {
                $rows[$type] = array_map(array($this, 'remove_extra_slashes'), $rows[$type]);
            }
        }

        $config = array(
            'is_old' => $is_old,
            'general' => $this->read_general(isset($stored['general']) ? $stored['general'] : array()),
            'post_types' => array(),
            'archive_types' => array(),
            'common' => array(),
            'types' => array(),
            'unmoved' => isset($stored['unmoved']) ? array_map('absint', (array) $stored['unmoved']) : array(),
            'idle' => array()
        );

        foreach ($rows as $type => $row) {
            $config['types'][$type] = array('values' => $this->read_type_values($type, $row), 'overrides' => array());
            if (empty($row['enabled'])) {
                // 1.0.3 で「有効」をオフにしていたタイプの選択。出力には使わず、1.0.3 に戻したときのために残す
                $config['idle'][$type] = array(
                    'post_types' => $this->to_key_list($row, 'post_types'),
                    'archive_types' => $this->to_key_list($row, 'archive_types')
                );
                continue;
            }
            foreach ($this->to_key_list($row, 'post_types') as $post_type) {
                if ($post_type !== 'attachment' && !isset($config['post_types'][$post_type])) {
                    $config['post_types'][$post_type] = $type;
                }
            }
            if ($type === 'webpage') {
                $config['archive_types'] = $this->to_key_list($row, 'archive_types');
            }
        }

        foreach (array_keys(KSSCTB_Fields::roles()) as $role) {
            if ($is_old) {
                $this->merge_old_roles($config, $rows, $role);
                continue;
            }
            $config['common'][$role] = $this->read_role($stored['common'], $role);
            foreach ($rows as $type => $row) {
                if (isset($row['overrides'][$role]) && is_array($row['overrides'][$role])) {
                    $config['types'][$type]['overrides'][$role] = $this->read_role($row['overrides'][$role], $role);
                }
            }
        }

        return $config;
    }

    private function read_general($values) {
        $general = array();
        foreach (KSSCTB_Fields::general_fields() as $key => $field) {
            $value = isset($values[$key]) ? $values[$key] : $field['default'];
            if ($field['format'] === 'choice') {
                $value = in_array($value, $field['choices'], true) ? $value : $field['default'];
            } else {
                $value = KSSCTB_Fields::sanitize($field['format'], $value);
            }
            $general[$key] = $value === '' ? $field['default'] : $value;
        }
        return $general;
    }

    private function read_type_values($type, $row) {
        $values = array();
        foreach (KSSCTB_Fields::type_fields($type) as $key => $field) {
            $values[$key] = KSSCTB_Fields::sanitize($field['format'], isset($row[$key]) ? $row[$key] : $field['default']);
        }
        return $values;
    }

    private function to_key_list($row, $key) {
        $list = isset($row[$key]) && is_array($row[$key]) ? array_filter($row[$key], 'is_string') : array();
        return array_values(array_unique(array_filter($list, 'strlen')));
    }

    /**
     * 空の役割
     */
    public static function empty_role() {
        $fields = array_fill_keys(array_keys(KSSCTB_Fields::entity_fields()), '');
        return array(
            'kind' => 'none',
            'user' => 0,
            'contact' => false,
            'organization' => $fields,
            'corporation' => $fields,
            'person' => array()
        );
    }

    /**
     * 著者・発行者・スポンサーのどれか 1 つを読む
     *
     * person には、この役割の設定に直接入っている人物の情報だけを入れる。
     * contact は、人物プロフィールの住所と電話番号も出すか（発行者・スポンサー）。
     */
    private function read_role($row, $role, &$broken = array()) {
        $roles = KSSCTB_Fields::roles();
        $kinds = KSSCTB_Fields::role_kinds();
        $result = self::empty_role();
        $broken = array();

        $kind = $this->text($row, $roles[$role]['type_key']);
        $result['kind'] = isset($kinds[$kind]) ? $kind : 'none';
        $result['user'] = absint($this->text($row, $role . '_person_user'));
        $result['contact'] = $role !== 'author' && $this->text($row, $role . '_person_contact') === '1';

        foreach (KSSCTB_Fields::entity_fields() as $key => $field) {
            foreach (array('organization', 'corporation') as $set) {
                $text = $this->text($row, KSSCTB_Fields::entity_key($role, $set, $key));
                $result[$set][$key] = $this->read_value($field, $text);
                if ($field['format'] === 'image' && $text !== '' && $result[$set][$key] === '') {
                    $broken[] = $set . '.' . $key;
                }
            }
        }

        foreach (KSSCTB_Fields::person_fields() as $key => $field) {
            if (empty($field['role_key'])) {
                continue;
            }
            $text = $this->text($row, $role . '_person_' . $field['role_key']);
            $value = $this->read_value($field, $text);
            if ($value !== '') {
                $result['person'][$key] = $value;
            } elseif ($field['format'] === 'image' && $text !== '') {
                $broken[] = 'person.' . $key;
            }
        }

        return $result;
    }

    /**
     * 保存されている値を、設定画面で保存したときと同じ形に整える（壊れた画像の URL は空にする）
     */
    private function read_value($field, $value) {
        if ($value === '') {
            return '';
        }
        $value = KSSCTB_Fields::sanitize($field['format'], $value);
        return $field['format'] === 'image' && !KSSCTB_Fields::is_image_url($value) ? '' : $value;
    }

    private function text($row, $key) {
        return isset($row[$key]) && is_scalar($row[$key]) && !is_bool($row[$key]) ? trim((string) $row[$key]) : '';
    }

    /**
     * 1.0.3 までの保存で増えた「\」を取り除く（It\\\'s → It's）
     */
    private function remove_extra_slashes($value) {
        for ($i = 0; $i < 30 && is_string($value) && preg_match('/\\\\[\'"\\\\]/', $value); $i++) {
            $value = stripslashes($value);
        }
        return $value;
    }

    /**
     * タイプごとに入っている 1.0.3 までの内容を、共通の設定と「このタイプだけ別」に分ける
     *
     * いちばん多くのタイプに使える内容を共通にする。出力の結果は変えない（ページに出ていなかった内容を
     * 足すと共通の出力が変わるときは、「このタイプだけ別」に残す）。
     */
    private function merge_old_roles(&$config, $rows, $role) {
        $read = array();
        $used = array();
        foreach ($rows as $type => $row) {
            $broken = array();
            $value = $this->read_role($row, $role, $broken);
            $read[$type] = array('value' => $value, 'broken' => $broken);
            if (in_array($type, $config['post_types'], true) || ($type === 'webpage' && !empty($config['archive_types']))) {
                $used[] = $type;
            }
        }
        if (!$used) {
            // どのタイプも使っていないときは、出力する内容が入っているタイプ
            $used = array_keys(array_filter($read, function ($item) {
                return $item['value']['kind'] !== 'none';
            }));
            $used = $used ? $used : array_keys($read);
        }

        $best = null;
        $best_count = 0;
        foreach ($used as $type) {
            $count = 0;
            foreach ($used as $other) {
                $count += $this->can_stand_for($read[$type], $read[$other], $role) ? 1 : 0;
            }
            if ($count > $best_count) {
                $best = $type;
                $best_count = $count;
            }
        }

        $common = $read[$best]['value'];
        foreach (array_unique(array_merge($used, array_keys($read))) as $type) {
            $item = $read[$type];
            $is_unused_default = $item['value']['kind'] === 'none' && !in_array($type, $used, true);
            $merged = $is_unused_default || $this->can_stand_for($read[$best], $item, $role)
                ? $this->add_hidden_values($common, $item['value'], $role)
                : null;
            $before = array('value' => $common, 'broken' => array());
            if ($merged && $this->can_stand_for(array('value' => $merged) + $before, $before, $role, $is_unused_default)) {
                $common = $merged;
            } else {
                $config['types'][$type]['overrides'][$role] = $item['value'];
            }
        }
        $config['common'][$role] = $common;
    }

    /**
     * $a の内容を $b の代わりに使っても、出力が変わらないか
     *
     * $b の画像の URL が 1.0.3 までの不具合で壊れているときは、違いに数えない（$a の画像で直る）。
     * $with_profile が true のときは、著者でも、人物プロフィールの空の項目を補うのに使う欄（住所と電話番号のほかの欄）を比べる。
     */
    private function can_stand_for($a, $b, $role, $with_profile = false) {
        $kind = $a['value']['kind'];
        if ($kind !== $b['value']['kind']) {
            return false;
        }
        if ($kind === 'none') {
            return true;
        }
        if ($kind === 'Person') {
            if ($a['value']['user'] !== $b['value']['user']) {
                return false;
            }
            $set = 'person';
            $keys = array_keys(KSSCTB_Fields::person_fields());
            if ($role === 'author') {
                $keys = $with_profile ? array_diff($keys, KSSCTB_Fields::private_person_keys()) : self::AUTHOR_ROLE_KEYS;
            }
        } else {
            $set = strtolower($kind);
            $keys = array_keys(KSSCTB_Fields::entity_fields());
        }
        foreach ($keys as $key) {
            $left = isset($a['value'][$set][$key]) ? $a['value'][$set][$key] : '';
            $right = isset($b['value'][$set][$key]) ? $b['value'][$set][$key] : '';
            if ($left !== $right && !in_array($set . '.' . $key, $b['broken'], true)) {
                return false;
            }
        }
        return true;
    }

    /**
     * ページに出ていなかった内容（選んでいない種類の欄と、著者の写真・URL 以外の欄）を、共通の設定へ足す
     *
     * @return array|null 足した設定。違う内容が両方に入っていて、1 つにまとめられないときは null
     */
    private function add_hidden_values($common, $value, $role) {
        foreach (array('organization', 'corporation') as $set) {
            if (strtolower($value['kind']) === $set || !array_filter($value[$set], 'strlen')) {
                continue;
            }
            // ほかの会社の内容と混ざらないように、まとめて移す
            if (array_filter($common[$set], 'strlen') && $common[$set] !== $value[$set]) {
                return null;
            }
            $common[$set] = $value[$set];
        }
        if ($value['person'] && ($value['kind'] !== 'Person' || $role === 'author')) {
            if ($common['user'] !== $value['user']) {
                if ($common['user'] || $common['person']) {
                    return null;
                }
                $common['user'] = $value['user'];
            }
            if (array_diff_assoc(array_intersect_key($value['person'], $common['person']), $common['person'])) {
                return null;
            }
            $common['person'] += $value['person'];
        }
        return $common;
    }

    /* ------------------------------------------------------------------
     * 人物プロフィール（ユーザーごと）
     * ---------------------------------------------------------------- */

    /**
     * この人の情報
     *
     * ユーザーに保存した値を使う。1.0.3 までの画面で著者・発行者・スポンサーの欄に入れた値を
     * まだユーザーの側へ移していないときは、空の項目をその値で補う。
     */
    public function get_person($user_id, $config = null) {
        if (isset($this->persons[$user_id])) {
            return $this->persons[$user_id];
        }
        $config = null === $config ? $this->get_config() : $config;
        $person = array();
        foreach (KSSCTB_Fields::person_fields() as $key => $field) {
            $value = get_user_meta($user_id, self::USER_META_PREFIX . $key, true);
            $person[$key] = $this->read_value($field, is_scalar($value) ? trim((string) $value) : '');
        }
        if (!empty($config['is_old']) || in_array((int) $user_id, $config['unmoved'], true)) {
            foreach ($this->get_old_person_values($user_id, $config) as $key => $value) {
                if ($person[$key] === '') {
                    $person[$key] = $value;
                }
            }
        }
        return $person;
    }

    /**
     * 著者・発行者・スポンサーの設定に入っている、この人の情報
     *
     * 住所と電話番号は、入れた役割の外へ広げない。
     */
    private function get_old_person_values($user_id, $config) {
        $values = array();
        $private = array_flip(KSSCTB_Fields::private_person_keys());
        foreach (array_keys(KSSCTB_Fields::roles()) as $role) {
            $candidates = array($config['common'][$role]);
            foreach ($config['types'] as $type) {
                if (isset($type['overrides'][$role])) {
                    $candidates[] = $type['overrides'][$role];
                }
            }
            foreach ($candidates as $candidate) {
                if ($user_id && $candidate['kind'] === 'Person' && $candidate['user'] === (int) $user_id) {
                    $values += array_diff_key($candidate['person'], $private);
                }
            }
        }
        return $values;
    }

    /**
     * この役割の設定にだけ入っている人物の情報を、出力に使うものと、使わないものに分ける
     *
     * 1.0.3 までは、発行者・スポンサーの人物と、著者の写真・URL を役割ごとに入れられた。
     * 著者のほかの欄は、入れてもページには出ていなかった。消えたように見えないように、設定画面で知らせる。
     *
     * $with_same が true のときは、人物プロフィールと同じ値も、どちらかに分ける。
     *
     * @return array 使うもの、使わないもの（人物プロフィールと同じ値は、どちらにも入れない）
     */
    public function split_person_values($role, $role_config, $config = null, $with_same = false) {
        $person = $role_config['user'] ? $this->get_person($role_config['user'], $config) : array();
        $used = array();
        $unused = array();
        // 人物プロフィールの住所と電話番号を使わない役割では、同じ値でも、この役割の値として残す
        $own = $role === 'author' || $role_config['contact'] ? array() : KSSCTB_Fields::private_person_keys();
        foreach ($role_config['person'] as $key => $value) {
            if (!$with_same && isset($person[$key]) && $person[$key] === $value && !in_array($key, $own, true)) {
                continue;
            }
            $is_used = $role === 'author'
                ? in_array($key, self::AUTHOR_ROLE_KEYS, true) && ($role_config['user'] || $key === 'profile_image')
                : $role_config['user'];
            if ($is_used && ($key !== 'profile_url' || KSSCTB_Fields::is_web_url($value))) {
                $used[$key] = $value;
            } else {
                $unused[$key] = $value;
            }
        }
        return array($used, $unused);
    }

    /**
     * 人物プロフィールが入っているユーザー
     */
    public function get_filled_users() {
        global $wpdb;
        $keys = array();
        foreach (array_keys(KSSCTB_Fields::person_fields()) as $key) {
            $keys[] = self::USER_META_PREFIX . $key;
        }
        $marks = implode(', ', array_fill(0, count($keys), '%s'));
        $ids = $wpdb->get_col($wpdb->prepare("SELECT DISTINCT user_id FROM {$wpdb->usermeta} WHERE meta_key IN ($marks)", $keys)); // phpcs:ignore WordPress.DB -- 全員分の情報を読まずに、入っている人だけを調べる
        return array_map('intval', $ids);
    }

    /**
     * 人物プロフィールを保存する
     *
     * @return bool 全部の項目を保存できたか
     */
    public function update_person($user_id, $values) {
        $is_saved = true;
        foreach (KSSCTB_Fields::person_fields() as $key => $field) {
            if (!array_key_exists($key, $values)) {
                continue;
            }
            $meta_key = self::USER_META_PREFIX . $key;
            $is_changed = $values[$key] === ''
                ? delete_user_meta($user_id, $meta_key)
                : update_user_meta($user_id, $meta_key, wp_slash($values[$key]));
            // 中身が同じときも false が返るので、いまの値と比べる
            if (!$is_changed && get_user_meta($user_id, $meta_key, true) !== $values[$key]) {
                $is_saved = false;
            }
        }
        return $is_saved;
    }

    /* ------------------------------------------------------------------
     * 保存
     * ---------------------------------------------------------------- */

    /**
     * 2 つの画面からの保存が重ならないように、順番を待つ
     *
     * 順番は、データベースに記録の行を作れた 1 人だけが取る（同じ名前の行は 1 つしか作れない）。
     * 記録は、この処理が終わったときに消す。
     *
     * @param array $users このあと人物プロフィールを書くユーザー
     * @return bool 順番が来たか
     */
    public function wait_turn($users = array()) {
        for ($i = 0; !$this->take_turn(); $i++) {
            if ($i === 20) {
                return false;
            }
            usleep(250000);
        }
        add_action('shutdown', function () {
            global $wpdb;
            $wpdb->delete(self::get_turn_table(), array('option_name' => self::TURN_NAME, 'option_value' => $this->turn)); // phpcs:ignore WordPress.DB
        });

        // 待っている間に保存された内容を読み直す
        foreach (array('alloptions', 'notoptions', self::OPTION_NAME) as $key) {
            wp_cache_delete($key, 'options');
        }
        $this->config = null;
        foreach (array_merge($users, $this->get_selected_users($this->get_config()), array(get_current_user_id())) as $user_id) {
            wp_cache_delete($user_id, 'user_meta');
        }
        return true;
    }

    /**
     * 順番を取る。途中で止まった保存の記録が残っているときは、時間がたっていれば片付ける
     */
    private function take_turn() {
        global $wpdb;
        $table = self::get_turn_table();
        $turn = $this->make_turn();
        // phpcs:disable WordPress.DB -- 1 回の問い合わせで「古いときだけ消す」「無いときだけ作る」を行う
        $wpdb->query($wpdb->prepare("DELETE FROM {$table} WHERE option_name = %s AND option_value < %s", self::TURN_NAME, sprintf('%.6F', microtime(true) - self::TURN_LIMIT)));
        $is_taken = 1 === $wpdb->query($wpdb->prepare("INSERT IGNORE INTO {$table} (option_name, option_value, autoload) VALUES (%s, %s, 'no')", self::TURN_NAME, $turn));
        // phpcs:enable
        $this->turn = $is_taken ? $turn : '';
        return $is_taken;
    }

    /**
     * 順番がまだ自分のものかを確かめて、記録の時刻を新しくする
     */
    private function keep_turn() {
        global $wpdb;
        $turn = $this->make_turn();
        $is_mine = 1 === $wpdb->update(self::get_turn_table(), array('option_value' => $turn), array('option_name' => self::TURN_NAME, 'option_value' => $this->turn)); // phpcs:ignore WordPress.DB
        // 書き込みに失敗しただけのときは、前の印のままで、もう一度確かめられる
        $this->turn = $is_mine ? $turn : $this->turn;
        return $is_mine;
    }

    /**
     * 記録に書く、保存ごとに違う印。時刻で始まるので、文字のままで古さをくらべられる
     */
    private function make_turn() {
        return sprintf('%.6F-%d', microtime(true), wp_rand());
    }

    /**
     * 人物プロフィールは全部のサイトで共通なので、順番の記録もメインのサイトの 1 か所に作る
     */
    private static function get_turn_table() {
        global $wpdb;
        return $wpdb->get_blog_prefix(get_main_site_id(get_main_network_id())) . 'options';
    }

    /**
     * 設定を保存する。先に wait_turn() で順番を取っておく
     *
     * @param array $config そろえた形の設定
     * @param array $persons ユーザー ID => 人物プロフィール（変えた人の分だけ）
     * @return bool 保存できたか
     */
    public function save($config, $persons = array()) {
        list($stored, $persons) = $this->prepare($config, $persons);
        return $this->write($persons, $stored);
    }

    /**
     * 人物プロフィールと設定を書く。書けないものがあったときは、書いた分を元に戻す
     *
     * @param array $persons ユーザー ID => 人物プロフィール
     * @param array|null $stored 設定。null のときは、設定を消す
     * @return bool 全部書けたか
     */
    private function write($persons, $stored) {
        $before = array();
        $is_done = true;
        // 先に人物を書く。途中で止まっても、移す前の値が設定の側に残る
        foreach ($persons as $user_id => $values) {
            foreach (array_keys($values) as $key) {
                $before[$user_id][$key] = get_user_meta($user_id, self::USER_META_PREFIX . $key, true);
            }
            $is_done = $this->keep_turn() && $this->update_person($user_id, $values);
            if (!$is_done) {
                break;
            }
        }
        $is_done = $is_done && $this->keep_turn() && $this->write_option($stored);
        // 順番が次の人へ移っているときは、その人の保存を消さないように、元には戻さない
        foreach ($is_done ? array() : $before as $user_id => $values) {
            if ($this->keep_turn()) {
                $this->update_person($user_id, $values);
            }
        }
        $this->config = null;
        return $is_done;
    }

    private function write_option($stored) {
        $now = get_option(self::OPTION_NAME);
        if (null === $stored) {
            // delete_option は、はじめから無いときも false を返す
            return $now === false || delete_option(self::OPTION_NAME);
        }
        // update_option は、中身が同じときも false を返す
        return maybe_serialize($now) === maybe_serialize($stored) || update_option(self::OPTION_NAME, $stored);
    }

    /**
     * データベースに書く内容（設定と、人物プロフィール）
     */
    private function prepare($config, $persons) {
        // 役割の設定に入っている人物の情報は、ユーザーの側へ移す
        $persons += $this->get_selected_persons();
        $config['unmoved'] = $this->get_unmoved_users($config);
        $config['idle'] = $this->get_config()['idle'];
        return array($this->to_storage($config, $persons), $persons);
    }

    /**
     * いまの内容の印。設定画面を開いたあとに、別の画面で変わったかを見分けるために使う
     *
     * @param int $user_id 人物プロフィールの印は、その人の ID。設定の印は 0
     */
    public function get_version($user_id = 0) {
        if (!$user_id) {
            return md5(maybe_serialize($this->get_config()));
        }
        $person = array_filter($this->get_person($user_id), 'strlen');
        return $person ? md5(maybe_serialize($person)) : '';
    }

    /**
     * 設定画面を開いたあとに、別の画面で変わったところを、上書きすることになるか
     *
     * @param array $versions 画面を開いたときの印
     */
    public function has_conflict($versions, $config, $persons) {
        list($stored) = $this->prepare($config, $persons);
        if ($versions['settings'] !== $this->get_version() && $this->read($stored) !== $this->get_config()) {
            return true;
        }
        foreach ($persons as $user_id => $values) {
            $version = isset($versions[$user_id]) ? $versions[$user_id] : '';
            if ($version !== $this->get_version($user_id) && $values !== $this->get_person($user_id)) {
                return true;
            }
        }
        return false;
    }

    /**
     * 著者・発行者・スポンサーに選ばれている人の、いまの人物プロフィール
     */
    private function get_selected_persons() {
        $persons = array();
        foreach ($this->get_selected_users($this->get_config()) as $user_id) {
            if (current_user_can('edit_user', $user_id)) {
                $persons[$user_id] = $this->get_person($user_id);
            }
        }
        return $persons;
    }

    /**
     * 役割の設定に入っている情報を、編集する権限が無くて、人物プロフィールへ移せない人
     */
    public function get_unmoved_users($config) {
        $stored = $this->get_config();
        $users = array();
        foreach ($this->get_selected_users($config) as $user_id) {
            if (
                ($stored['is_old'] || in_array($user_id, $stored['unmoved'], true))
                && !current_user_can('edit_user', $user_id)
                && array_filter($this->get_old_person_values($user_id, $stored), 'strlen')
            ) {
                $users[] = $user_id;
            }
        }
        return $users;
    }

    /**
     * 著者・発行者・スポンサーに選ばれているユーザー
     */
    public function get_selected_users($config) {
        $users = array();
        foreach (array_keys(KSSCTB_Fields::roles()) as $role) {
            $roles = array($config['common'][$role]);
            foreach ($config['types'] as $type) {
                if (isset($type['overrides'][$role])) {
                    $roles[] = $type['overrides'][$role];
                }
            }
            foreach ($roles as $item) {
                if ($item['kind'] === 'Person' && $item['user']) {
                    $users[$item['user']] = $item['user'];
                }
            }
        }
        return array_values($users);
    }

    /**
     * 保存する形にする
     *
     * 各タイプにも 1.0.3 が読む形で書いておくので、1.0.3 に戻しても同じ設定で動く。
     */
    public function to_storage($config, $persons = array()) {
        $stored = array('general' => $config['general'], 'common' => array(), 'unmoved' => isset($config['unmoved']) ? $config['unmoved'] : array());
        foreach ($config['common'] as $role => $value) {
            $stored['common'] += $this->flatten_role($role, $value);
        }

        foreach (array_keys(KSSCTB_Fields::types()) as $type) {
            $post_types = array_map('strval', array_keys($config['post_types'], $type, true));
            $archive_types = $type === 'webpage' ? $config['archive_types'] : array();
            $row = array(
                'enabled' => !empty($post_types) || !empty($archive_types),
                'post_types' => $post_types,
                'archive_types' => $archive_types,
                'overrides' => array()
            );
            if (!$row['enabled'] && isset($config['idle'][$type])) {
                $row = $config['idle'][$type] + $row;
            }
            foreach ($config['common'] as $role => $value) {
                if (isset($config['types'][$type]['overrides'][$role])) {
                    $value = $config['types'][$type]['overrides'][$role];
                    $row['overrides'][$role] = $this->flatten_role($role, $value);
                }
                if ($role !== 'author' && $value['kind'] === 'Person' && $value['user']) {
                    // 1.0.3 の発行者・スポンサーは、人物プロフィールを読まない
                    $person = isset($persons[$value['user']]) ? $persons[$value['user']] : $this->get_person($value['user']);
                    $hidden = $value['contact'] ? array() : KSSCTB_Fields::private_person_keys();
                    $value['person'] += array_diff_key($person, array_flip($hidden));
                }
                $row += $this->flatten_role($role, $value);
            }
            $stored[$type] = $row + $config['types'][$type]['values'];
        }

        return $stored;
    }

    private function flatten_role($role, $value) {
        $roles = KSSCTB_Fields::roles();
        $flat = array(
            $roles[$role]['type_key'] => $value['kind'],
            $role . '_person_user' => $value['user'] ? (string) $value['user'] : ''
        );
        if ($role !== 'author') {
            $flat[$role . '_person_contact'] = $value['contact'] ? '1' : '';
        }
        foreach (KSSCTB_Fields::person_fields() as $key => $field) {
            if (!empty($field['role_key'])) {
                $flat[$role . '_person_' . $field['role_key']] = isset($value['person'][$key]) ? $value['person'][$key] : '';
            }
        }
        foreach (array('organization', 'corporation') as $set) {
            foreach (array_keys(KSSCTB_Fields::entity_fields()) as $key) {
                $flat[KSSCTB_Fields::entity_key($role, $set, $key)] = $value[$set][$key];
            }
        }
        return $flat;
    }

    /**
     * 設定を初期状態に戻す。先に wait_turn() で順番を取っておく
     *
     * @param bool $with_persons 人物プロフィールも消すか
     * @param bool $has_kept 編集する権限が無くて、人物プロフィールを残した人がいるか
     * @return bool 初期状態に戻せたか
     */
    public function reset($with_persons = false, &$has_kept = false) {
        // 人物プロフィールを残すときは、役割の設定に入っている人物の情報を移してから、設定を消す
        $persons = $with_persons ? $this->get_emptied_persons($has_kept) : $this->get_selected_persons();
        return $this->write($persons, null);
    }

    /**
     * 人物プロフィールを消す人（全部の欄を空にしたもの）
     *
     * 人物プロフィールは全部のサイトで共通なので、ほかのサイトだけにいて、このサイトで選ばれていない人の分は
     * 消さない（操作している本人の分は消す）。編集する権限の無い人の分は残す。
     */
    private function get_emptied_persons(&$has_kept) {
        $users = array_merge($this->get_selected_users($this->get_config()), array(get_current_user_id()));
        $persons = array();
        foreach ($this->get_filled_users() as $user_id) {
            if (!in_array($user_id, $users, true) && !is_user_member_of_blog($user_id)) {
                continue;
            }
            if (!current_user_can('edit_user', $user_id)) {
                $has_kept = true;
                continue;
            }
            $persons[$user_id] = array_fill_keys(array_keys(KSSCTB_Fields::person_fields()), '');
        }
        return $persons;
    }

    /**
     * 全員の人物プロフィールを消す（プラグインを削除したとき）
     */
    public static function delete_all_persons() {
        foreach (array_keys(KSSCTB_Fields::person_fields()) as $key) {
            delete_metadata('user', 0, self::USER_META_PREFIX . $key, '', true);
        }
    }

    /**
     * 順番待ちの記録を消す（プラグインを削除したとき）
     */
    public static function delete_turn() {
        global $wpdb;
        $wpdb->delete(self::get_turn_table(), array('option_name' => self::TURN_NAME)); // phpcs:ignore WordPress.DB
    }
}
