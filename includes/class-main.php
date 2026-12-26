<?php
/**
 * プラグインの入り口（管理画面と、公開しているページの処理を始める）
 */

if (!defined('ABSPATH')) {
    exit;
}

class KSSCTB_Main {
    private static $instance = null;

    public static function get_instance() {
        if (null === self::$instance) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    private function __construct() {
        add_action('plugins_loaded', array($this, 'init'));
        add_filter('plugin_action_links_' . plugin_basename(KSSCTB_PLUGIN_FILE), array($this, 'add_settings_link'));
    }

    public function init() {
        if (is_admin()) {
            KSSCTB_Admin::get_instance();
            KSSCTB_Post_Box::get_instance();
        } else {
            KSSCTB_Frontend::get_instance();
            if (KSSCTB_Preview::is_requested()) {
                new KSSCTB_Preview();
            }
        }
    }

    /**
     * プラグイン一覧の画面に「設定」のリンクを出す
     */
    public function add_settings_link($links) {
        array_unshift($links, '<a href="' . esc_url(KSSCTB_Admin::get_page_url()) . '">設定</a>');
        return $links;
    }
}
