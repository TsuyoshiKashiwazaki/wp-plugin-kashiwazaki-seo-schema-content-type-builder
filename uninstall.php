<?php
/**
 * プラグインを削除したときの処理
 *
 * 「その他」タブで「設定・人物プロフィール・記事に入れた分野も消す」をオンにしているときだけ、保存した内容を消す。
 */
if (!defined('WP_UNINSTALL_PLUGIN')) {
    exit;
}

// 同じプラグインが別のフォルダーで動いているときは、同じ設定を使っているので消さない
if (defined('KSSCTB_PLUGIN_DIR') && untrailingslashit(KSSCTB_PLUGIN_DIR) !== __DIR__) {
    return;
}

require_once __DIR__ . '/includes/class-fields.php';
require_once __DIR__ . '/includes/class-settings.php';

$kssctb_site_ids = is_multisite() ? get_sites(array('fields' => 'ids', 'number' => 0)) : array(0);
$kssctb_used_sites = 0;
$kssctb_kept_sites = 0;
$kssctb_cleared_sites = 0;

foreach ($kssctb_site_ids as $kssctb_site_id) {
    $kssctb_plugins = array();
    if ($kssctb_site_id) {
        switch_to_blog($kssctb_site_id);
        // ネットワーク全体で動いているプラグイン（ネットワークが 2 つ以上あるときも、そのサイトのネットワークのもの）
        $kssctb_plugins = array_keys((array) get_network_option(get_site($kssctb_site_id)->network_id, 'active_sitewide_plugins', array()));
    }

    // このサイトだけで、別のフォルダーの同じプラグインが動いていることもある
    $kssctb_is_used = false;
    foreach (array_merge($kssctb_plugins, (array) get_option('active_plugins', array())) as $kssctb_plugin) {
        if ($kssctb_plugin !== WP_UNINSTALL_PLUGIN && basename($kssctb_plugin) === basename(WP_UNINSTALL_PLUGIN)) {
            $kssctb_is_used = true;
        }
    }

    $kssctb_stored = get_option(KSSCTB_Settings::OPTION_NAME);
    if ($kssctb_is_used) {
        $kssctb_used_sites++;
    } elseif (!empty($kssctb_stored['general']['delete_data_on_uninstall'])) {
        delete_option(KSSCTB_Settings::OPTION_NAME);
        delete_post_meta_by_key('_kssctb_article_section');
        $kssctb_cleared_sites++;
    } elseif (is_array($kssctb_stored)) {
        $kssctb_kept_sites++;
    }

    if ($kssctb_site_id) {
        restore_current_blog();
    }
}

// 人物プロフィールは全部のサイトで共通なので、設定を残すサイトが無いときだけ消す
if ($kssctb_cleared_sites > 0 && $kssctb_kept_sites + $kssctb_used_sites === 0) {
    KSSCTB_Settings::delete_all_persons();
}
// 保存の途中で止まったときに残る、順番待ちの記録も、全部のサイトで 1 つ。どのサイトでも動いていないときだけ消す
if ($kssctb_used_sites === 0) {
    KSSCTB_Settings::delete_turn();
}
