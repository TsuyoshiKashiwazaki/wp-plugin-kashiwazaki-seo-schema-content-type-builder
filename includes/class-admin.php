<?php
/**
 * 設定画面
 */
if (!defined('ABSPATH')) {
    exit;
}

class KSSCTB_Admin {
    const PAGE_SLUG = 'kssctb-settings';
    const MANUAL_URL = 'https://tsuyoshikashiwazaki.github.io/wp-plugin-kashiwazaki-seo-schema-content-type-builder/';
    const PREVIEW_POSTS = 5;

    private static $instance = null;

    public static function get_instance() {
        if (null === self::$instance) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    private function __construct() {
        add_action('admin_menu', array($this, 'add_admin_menu'));
        add_action('admin_enqueue_scripts', array($this, 'enqueue_admin_scripts'));
        add_action('wp_ajax_kssctb_save_settings', array($this, 'ajax_save_settings'));
        add_action('wp_ajax_kssctb_reset_settings', array($this, 'ajax_reset_settings'));
        add_action('wp_ajax_kssctb_preview_pages', array($this, 'ajax_preview_pages'));
        add_action('wp_ajax_kssctb_check_settings', array($this, 'ajax_check_settings'));
    }

    public static function get_page_url() {
        return admin_url('admin.php?page=' . self::PAGE_SLUG);
    }

    public function add_admin_menu() {
        add_menu_page(
            'Kashiwazaki SEO Schema Content Type Builder',
            'Kashiwazaki SEO Schema Content Type Builder',
            'manage_options',
            self::PAGE_SLUG,
            array($this, 'render_admin_page'),
            'dashicons-editor-code',
            81
        );
    }

    /**
     * タブの名前と、そのタブを説明しているマニュアルのページ
     */
    private function get_tabs() {
        return array(
            'pages' => array('label' => '出力するページ', 'manual' => 'schema-settings.html'),
            'roles' => array('label' => '著者・発行者', 'manual' => 'roles.html'),
            'persons' => array('label' => '人物プロフィール', 'manual' => 'persons.html'),
            'types' => array('label' => 'タイプ別の設定', 'manual' => 'types.html'),
            'breadcrumb' => array('label' => 'パンくずリスト', 'manual' => 'breadcrumb.html'),
            'preview' => array('label' => '出力の確認', 'manual' => 'preview.html'),
            'other' => array('label' => 'その他', 'manual' => 'other.html')
        );
    }

    /**
     * マニュアルの場所。プラグインに同じ版のマニュアルが入っていれば、そちらを開く
     */
    private function get_manual_url() {
        return file_exists(KSSCTB_PLUGIN_DIR . 'docs/roles.html') ? KSSCTB_PLUGIN_URL . 'docs/' : self::MANUAL_URL;
    }

    public function enqueue_admin_scripts($hook) {
        if ($hook !== 'toplevel_page_' . self::PAGE_SLUG) {
            return;
        }

        wp_enqueue_media();
        foreach (array('css', 'js') as $type) {
            $file = 'assets/' . $type . '/admin.' . $type;
            $version = KSSCTB_VERSION . '.' . (int) filemtime(KSSCTB_PLUGIN_DIR . $file);
            if ($type === 'css') {
                wp_enqueue_style('kssctb-admin', KSSCTB_PLUGIN_URL . $file, array(), $version);
            } else {
                wp_enqueue_script('kssctb-admin', KSSCTB_PLUGIN_URL . $file, array('jquery'), $version, true);
            }
        }
        wp_add_inline_script(
            'kssctb-admin',
            'window.kssctbAdmin = ' . wp_json_encode($this->get_screen_data(), JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE) . ';',
            'before'
        );
    }

    public function render_admin_page() {
        if (!current_user_can('manage_options')) {
            wp_die('この画面を開く権限がありません。');
        }
        ?>
        <div class="wrap kssctb-wrap" id="kssctb-app" data-manual="<?php echo esc_url($this->get_manual_url()); ?>">
            <div class="kssctb-header">
                <h1>Kashiwazaki SEO Schema Content Type Builder</h1>
                <a class="kssctb-manual" href="<?php echo esc_url($this->get_manual_url()); ?>" target="_blank" rel="noopener"><span class="dashicons dashicons-external" aria-hidden="true"></span>マニュアル</a>
            </div>
            <hr class="wp-header-end">
            <nav class="nav-tab-wrapper kssctb-tabs" aria-label="設定の種類">
                <?php foreach ($this->get_tabs() as $slug => $tab) : ?>
                    <a href="#<?php echo esc_attr($slug); ?>" class="nav-tab" data-tab="<?php echo esc_attr($slug); ?>" data-manual="<?php echo esc_attr($tab['manual']); ?>"><?php echo esc_html($tab['label']); ?></a>
                <?php endforeach; ?>
            </nav>
            <noscript><div class="notice notice-error inline"><p>この画面を使うには、ブラウザの JavaScript をオンにしてください。</p></div></noscript>
            <?php foreach ($this->get_tabs() as $slug => $tab) : ?>
                <section class="kssctb-panel" id="kssctb-panel-<?php echo esc_attr($slug); ?>" data-panel="<?php echo esc_attr($slug); ?>" aria-label="<?php echo esc_attr($tab['label']); ?>" hidden></section>
            <?php endforeach; ?>
            <div class="kssctb-savebar">
                <button type="button" class="button button-primary" id="kssctb-save">変更を保存</button>
                <span class="kssctb-status" id="kssctb-status" role="status" aria-live="polite"></span>
            </div>
        </div>
        <?php
    }

    /* ------------------------------------------------------------------
     * 画面に渡すデータ
     * ---------------------------------------------------------------- */

    private function get_screen_data() {
        $settings = KSSCTB_Settings::get_instance();
        $config = $settings->get_config();
        $types = array();
        foreach (KSSCTB_Fields::types() as $type => $schema_type) {
            $types[$type] = array(
                'name' => $schema_type,
                'description' => KSSCTB_Fields::type_description($type),
                'fields' => (object) KSSCTB_Fields::type_fields($type)
            );
        }

        return array(
            'ajaxUrl' => admin_url('admin-ajax.php'),
            'nonce' => wp_create_nonce(KSSCTB_Form::NONCE_ACTION),
            'state' => $this->to_state($config),
            'types' => $types,
            'roles' => KSSCTB_Fields::roles(),
            'kinds' => KSSCTB_Fields::role_kinds(),
            'entityFields' => KSSCTB_Fields::entity_fields(),
            'personFields' => KSSCTB_Fields::person_fields(),
            'generalFields' => KSSCTB_Fields::general_fields(),
            'postTypes' => $this->get_post_type_rows($config),
            'archives' => $this->get_archive_rows($config),
            'currentUser' => get_current_user_id(),
            'profileUrl' => get_edit_profile_url(),
            'userEditUrl' => self_admin_url('user-edit.php?user_id='),
            'isMultisite' => is_multisite(),
            'site' => array(
                'name' => $this->to_plain(get_bloginfo('name')),
                'url' => home_url('/'),
                'logo' => $this->get_site_logo()
            )
        ) + $this->get_user_data($config);
    }

    /**
     * 画面には文字として出すので、タグと &amp; のような書き方を元に戻しておく
     */
    private function to_plain($html) {
        return trim(html_entity_decode(wp_strip_all_tags((string) $html), ENT_QUOTES, 'UTF-8'));
    }

    private function get_site_logo() {
        $logo = wp_get_attachment_image_url((int) get_theme_mod('custom_logo'), 'full');
        return (string) ($logo ? $logo : get_site_icon_url(512));
    }

    /**
     * 画面で書き換える設定
     */
    private function to_state($config) {
        $state = array(
            'general' => $config['general'],
            'postTypes' => (object) $config['post_types'],
            'archives' => $config['archive_types'],
            'common' => array(),
            'types' => array()
        );
        foreach ($config['common'] as $role => $value) {
            $state['common'][$role] = $this->role_to_state($role, $value, $config);
        }
        foreach ($config['types'] as $type => $item) {
            $overrides = array();
            foreach ($item['overrides'] as $role => $value) {
                $overrides[$role] = $this->role_to_state($role, $value, $config);
            }
            $state['types'][$type] = array('values' => (object) $item['values'], 'overrides' => (object) $overrides);
        }
        return $state;
    }

    private function role_to_state($role, $value, $config) {
        // 「出力しない」の行に残っている値は、人物プロフィールと同じ値も、行の側に残す
        list($used, $unused) = KSSCTB_Settings::get_instance()->split_person_values($role, $value, $config, $value['kind'] === 'none');
        // この人の情報を変えられないときは、役割の側に入っている値をそのまま残す
        if (!$value['user'] || current_user_can('edit_user', $value['user'])) {
            $value['person'] = $used + $unused;
        }
        $value['person'] = (object) $value['person'];
        $value['unused'] = array_keys($unused);
        return $value;
    }

    /**
     * 投稿タイプの一覧（出力するページの表）
     */
    private function get_post_type_rows($config) {
        $rows = array();
        foreach (get_post_types(array('public' => true), 'objects') as $post_type) {
            if ($post_type->name === 'attachment' || !is_post_type_viewable($post_type)) {
                continue;
            }
            $count = wp_count_posts($post_type->name);
            $rows[] = array(
                'name' => $post_type->name,
                'label' => $this->to_plain($post_type->labels->name),
                'count' => isset($count->publish) ? (int) $count->publish : 0,
                'registered' => true
            );
        }
        foreach (array_diff(array_keys($config['post_types']), wp_list_pluck($rows, 'name')) as $name) {
            $rows[] = array('name' => (string) $name, 'label' => (string) $name, 'count' => 0, 'registered' => false);
        }
        return $rows;
    }

    /**
     * 一覧ページの種類
     */
    private function get_archive_labels() {
        $labels = array();
        if (get_option('show_on_front') !== 'page') {
            $labels['home'] = 'トップページ（新しい投稿の一覧）';
        } elseif (get_option('page_for_posts')) {
            $labels['home'] = '投稿ページ（' . get_the_title(get_option('page_for_posts')) . '）';
        }
        $labels += array(
            'category' => 'カテゴリーページ',
            'post_tag' => 'タグページ',
            'author' => '投稿者の一覧ページ',
            'date' => '日付の一覧ページ'
        );
        foreach (get_taxonomies(array('public' => true, '_builtin' => false), 'objects') as $taxonomy) {
            if ($taxonomy->publicly_queryable) {
                $labels[$taxonomy->name] = $taxonomy->labels->name . 'の一覧ページ';
            }
        }
        foreach (get_post_types(array('public' => true, '_builtin' => false), 'objects') as $post_type) {
            if ($post_type->has_archive && is_post_type_viewable($post_type)) {
                $labels['post_type_archive_' . $post_type->name] = $post_type->labels->name . 'の一覧ページ';
            }
        }

        /**
         * 一覧ページの種類を足す（表示中かどうかは kssctb_current_archive_type で返す）
         *
         * @param array $labels 種類の名前 => 画面に出す名前
         */
        return (array) apply_filters('kssctb_archive_types', $labels);
    }

    private function get_archive_rows($config) {
        $rows = array();
        foreach ($this->get_archive_labels() as $name => $label) {
            $rows[] = array(
                'name' => (string) $name,
                'label' => $this->to_plain($label),
                'registered' => true,
                'recommended' => in_array($name, array('home', 'category', 'post_tag', 'author', 'date'), true)
            );
        }
        foreach (array_diff($config['archive_types'], wp_list_pluck($rows, 'name')) as $name) {
            $rows[] = array('name' => $name, 'label' => $name, 'registered' => false, 'recommended' => false);
        }
        return $rows;
    }

    /**
     * 著者に選べる人（投稿できる人・公開した記事がある人・すでに選ばれている人・操作している本人）
     */
    private function get_user_data($config) {
        global $wp_version;
        $settings = KSSCTB_Settings::get_instance();
        $selected = $settings->get_selected_users($config);
        $selected[] = get_current_user_id();
        // 人数が多いサイトのために、使う項目だけを読む
        $list = array('fields' => array('ID', 'display_name'), 'orderby' => 'display_name', 'order' => 'ASC');
        $writers = get_users($list + (version_compare($wp_version, '5.9', '<') ? array('role__in' => $this->get_writer_roles()) : array('capability' => 'edit_posts')));
        $authors = get_users($list + array('has_published_posts' => true));
        $others = get_users($list + array('blog_id' => 0, 'include' => $selected));

        $users = array();
        foreach (array_merge($others, $writers, $authors) as $user) {
            $id = (int) $user->ID;
            $users[$id] = array('id' => $id, 'name' => $this->to_plain($user->display_name), 'canEdit' => current_user_can('edit_user', $id));
        }
        uasort($users, array($this, 'compare_users'));

        $persons = array();
        $versions = array('settings' => $settings->get_version());
        $filled = array_intersect(array_keys($users), array_merge($selected, $settings->get_filled_users()));
        update_meta_cache('user', $filled);
        foreach ($filled as $id) {
            $persons[$id] = $settings->get_person($id, $config);
            $versions[$id] = $settings->get_version($id);
        }

        return array(
            'users' => array_values($users),
            'unmoved' => $settings->get_unmoved_users($config),
            'persons' => (object) $persons,
            'versions' => $versions
        );
    }

    private function compare_users($a, $b) {
        return strcoll($a['name'], $b['name']);
    }

    /* ------------------------------------------------------------------
     * 画面からの操作
     * ---------------------------------------------------------------- */

    private function check_request() {
        if (!current_user_can('manage_options')) {
            wp_send_json_error(array('message' => 'この操作をする権限がありません。ログインし直してください。'));
        }
        if (!check_ajax_referer(KSSCTB_Form::NONCE_ACTION, 'nonce', false)) {
            // 画面を長い時間開いたままにしていたとき。新しい合言葉を渡して、画面の側でもう一度送る
            wp_send_json_error(array('code' => 'expired', 'nonce' => wp_create_nonce(KSSCTB_Form::NONCE_ACTION)));
        }
    }

    /**
     * 送られてきた設定を整える。直してほしい項目があれば、画面に知らせて終わる
     *
     * @param string $message 直してほしい項目があるときの文
     * @return array 設定と、人物プロフィール
     */
    private function get_checked_settings($message) {
        $payload = KSSCTB_Form::get_payload();
        if (null === $payload) {
            wp_send_json_error(array('message' => '設定を受け取れませんでした。ページを読み込み直してから、もう一度お試しください。'));
        }
        $errors = array();
        $config = KSSCTB_Form::to_config($payload, $errors);
        $persons = KSSCTB_Form::to_persons($payload, $errors);
        if ($errors) {
            wp_send_json_error(array('message' => $message, 'errors' => $errors));
        }
        return array($config, $persons);
    }

    /**
     * 別の画面の保存が終わるのを待つ
     */
    private function wait_turn($users = array()) {
        if (!KSSCTB_Settings::get_instance()->wait_turn($users)) {
            wp_send_json_error(array('message' => '別の画面で保存しているところか、データベースに書き込めない状態なので、何も変えていません。少し待って、もう一度お試しください。'));
        }
    }

    public function ajax_save_settings() {
        $this->check_request();
        list($config, $persons) = $this->get_checked_settings('直してほしい項目があるので、まだ保存していません。');
        $this->wait_turn(array_keys($persons));
        $settings = KSSCTB_Settings::get_instance();
        $versions = isset($_POST['versions']) && is_string($_POST['versions']) ? json_decode(wp_unslash($_POST['versions']), true) : null; // phpcs:ignore WordPress.Security -- check_request() で確認済み。印は比べるだけに使う
        if (isset($versions['settings']) && empty($_POST['overwrite']) && $settings->has_conflict($versions, $config, $persons)) { // phpcs:ignore WordPress.Security.NonceVerification -- check_request() で確認済み
            wp_send_json_error(array('code' => 'conflict', 'message' => 'この画面を開いたあとに、別の画面で設定が変わっています。このまま保存すると、その変更は消えます。保存しますか？'));
        }
        if (!$settings->save($config, $persons)) {
            wp_send_json_error(array('message' => 'データベースに書き込めなかったので、保存できませんでした。時間をおいて、もう一度お試しください。'));
        }
        $this->send_screen_data('保存しました。' . KSSCTB_Form::get_lost_message());
    }

    /**
     * 出力を確かめる前に、直してほしい項目が無いかを見る
     */
    public function ajax_check_settings() {
        $this->check_request();
        $this->get_checked_settings('直してほしい項目があるので、まだ確かめられません。');
        wp_send_json_success(array('nonce' => wp_create_nonce(KSSCTB_Form::NONCE_ACTION)));
    }

    public function ajax_reset_settings() {
        $this->check_request();
        $with_persons = isset($_POST['persons']) && $_POST['persons'] === '1'; // phpcs:ignore WordPress.Security.NonceVerification -- check_request() で確認済み
        $has_kept = false;
        $this->wait_turn();
        if (!KSSCTB_Settings::get_instance()->reset($with_persons, $has_kept)) {
            wp_send_json_error(array('message' => 'データベースに書き込めなかったので、初期状態に戻せませんでした。時間をおいて、もう一度お試しください。'));
        }
        $this->send_screen_data('設定を初期状態に戻しました。' . ($has_kept ? '編集する権限が無い人の人物プロフィールは、残しています。' : ''));
    }

    private function send_screen_data($message) {
        $names = array('state', 'users', 'unmoved', 'persons', 'versions', 'postTypes', 'archives');
        wp_send_json_success(array('message' => $message) + array_intersect_key($this->get_screen_data(), array_flip($names)));
    }

    /**
     * 出力を確認できるページの一覧
     */
    public function ajax_preview_pages() {
        $this->check_request();
        $config = KSSCTB_Settings::get_instance()->get_config();
        $groups = array();
        foreach ($this->get_post_type_rows($config) as $row) {
            if (!$row['registered'] || !$row['count']) {
                continue;
            }
            $pages = array();
            $posts = get_posts(array(
                'post_type' => $row['name'],
                'post_status' => 'publish',
                'has_password' => false,
                'posts_per_page' => self::PREVIEW_POSTS,
                'suppress_filters' => true
            ));
            foreach ($posts as $post) {
                $title = $this->to_plain(get_the_title($post));
                $pages[] = array('label' => $title === '' ? '（題名なし）' : $title, 'url' => get_permalink($post));
            }
            if ($pages) {
                $groups[] = array('label' => $row['label'], 'pages' => $pages);
            }
        }

        $labels = $this->get_archive_labels();
        $archives = array();
        foreach ($this->get_archive_examples() as $name => $url) {
            if (isset($labels[$name]) && is_string($url) && $url !== '') {
                $archives[] = array('label' => $this->to_plain($labels[$name]), 'url' => $url);
            }
        }
        if ($archives) {
            $groups[] = array('label' => '一覧ページ', 'pages' => $archives);
        }
        wp_send_json_success(array('groups' => $groups));
    }

    /**
     * 一覧ページの見本（種類 => URL）
     */
    private function get_archive_examples() {
        $posts_page = get_option('show_on_front') === 'page' ? (int) get_option('page_for_posts') : 0;
        $examples = array('home' => $posts_page ? get_permalink($posts_page) : home_url('/'));

        foreach (get_post_types(array('public' => true, '_builtin' => false), 'names') as $name) {
            $examples['post_type_archive_' . $name] = get_post_type_archive_link($name);
        }
        foreach (get_taxonomies(array('public' => true), 'names') as $name) {
            $terms = get_terms(array('taxonomy' => $name, 'hide_empty' => true, 'number' => 1, 'orderby' => 'count', 'order' => 'DESC'));
            if (is_array($terms) && $terms) {
                $examples[$name] = get_term_link($terms[0]);
            }
        }
        $latest = get_posts(array('post_type' => 'post', 'post_status' => 'publish', 'posts_per_page' => 1));
        if ($latest) {
            $examples['author'] = get_author_posts_url($latest[0]->post_author);
            $examples['date'] = get_month_link(get_the_date('Y', $latest[0]), get_the_date('n', $latest[0]));
        }
        return $examples;
    }

    /**
     * 投稿できる権限グループの名前（WordPress 5.8 までは、人を権限の名前（capability）で探せない）
     * 人に直接付けた権限も、権限グループと同じ所に入っているので、権限の名前も入れる
     */
    private function get_writer_roles() {
        $names = array('edit_posts');
        foreach (wp_roles()->roles as $name => $role) {
            if (!empty($role['capabilities']['edit_posts'])) {
                $names[] = $name;
            }
        }
        return $names;
    }
}
