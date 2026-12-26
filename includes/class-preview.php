<?php
/**
 * 保存する前の設定で、実際のページの出力を確かめる
 *
 * 設定画面から公開中のページへ設定を送ると、その設定で作った構造化データがページに入る。
 * 使えるのは、設定を変えられる人だけ。設定は保存しない。
 */
if (!defined('ABSPATH')) {
    exit;
}

class KSSCTB_Preview {
    const FIELD = 'kssctb_preview';

    // 確かめた依頼のときだけ入る
    private static $current = null;
    private $user_id = 0;

    public function __construct() {
        add_action('init', array($this, 'start'), 0);
    }

    public static function is_requested() {
        return isset($_POST[self::FIELD]); // phpcs:ignore WordPress.Security.NonceVerification -- start() で確かめる
    }

    public function start() {
        $nonce = isset($_POST[self::FIELD]) && is_string($_POST[self::FIELD]) ? sanitize_key($_POST[self::FIELD]) : '';
        if (!current_user_can('manage_options') || !wp_verify_nonce($nonce, KSSCTB_Form::NONCE_ACTION)) {
            return;
        }
        $payload = KSSCTB_Form::get_payload();
        if (null === $payload) {
            return;
        }

        $errors = array();
        $config = KSSCTB_Form::to_config($payload, $errors);
        KSSCTB_Settings::get_instance()->use_config($config, KSSCTB_Form::to_persons($payload, $errors));

        // 保存していない設定の出力を、キャッシュに残さない
        nocache_headers();
        if (!defined('DONOTCACHEPAGE')) {
            define('DONOTCACHEPAGE', true); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals -- キャッシュのプラグインが共通で見る名前
        }
        add_action('pre_get_posts', array($this, 'show_public_posts'));
        $this->user_id = get_current_user_id();
        self::$current = $this;
        // テーマのファイルを読み込む直前（KSSCTB_Frontend が抜粋を読むより前）から。その処理を通らないテーマでは、<head> から
        add_filter('template_include', array($this, 'start_visitor_view'), PHP_INT_MAX - 1);
        add_action('wp_head', array($this, 'start_visitor_view'), 4);
    }

    /**
     * ページを表示して、構造化データを作り終わるまで、ログインしていない人として扱う（検索エンジンが受け取る内容にする）
     *
     * 本文から作る内容は、ページに表示された文だけで作るので、ページの表示も、ログインしていない人のものにする。
     */
    public function start_visitor_view($template = null) {
        wp_set_current_user(0);
        return $template;
    }

    /**
     * ログインしている人にだけ見える非公開の記事を、一覧に入れない
     */
    public function show_public_posts($query) {
        if ($query->is_main_query() && !$query->is_singular() && !$query->get('post_status')) {
            $query->set('post_status', array_values(get_post_stati(array('public' => true))));
        }
    }

    /**
     * 設定画面が読み取る結果を出す（構造化データを作った直後に、KSSCTB_Frontend が呼ぶ）
     *
     * @param array $result このページに出力した内容（json・reason・notes）
     */
    public static function print_result($result) {
        if (!self::$current) {
            return;
        }
        wp_set_current_user(self::$current->user_id);
        self::$current = null;
        echo '<script type="application/json" class="kssctb-preview">';
        echo wp_json_encode($result, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_INVALID_UTF8_SUBSTITUTE); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- JSON_HEX_TAG で < と > を置き換え済み
        echo "</script>\n";
    }
}
