<?php
/**
 * Plugin Name: Kashiwazaki SEO Schema Content Type Builder
 * Plugin URI: https://www.tsuyoshikashiwazaki.jp
 * Description: 投稿タイプや一覧ページごとに、構造化データ（JSON-LD）を自動で出力する SEO プラグイン。Article・NewsArticle・BlogPosting・WebPage・CollectionPage・ProfilePage と、著者・発行者・スポンサー、パンくずリストに対応しています。
 * Version:     1.0.4
 * Requires at least: 5.0
 * Requires PHP: 7.2
 * Author:      柏崎剛 (Tsuyoshi Kashiwazaki)
 * Author URI:  https://www.tsuyoshikashiwazaki.jp/profile/
 * License:     GPL-2.0-or-later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: kashiwazaki-seo-schema-content-type-builder
 */

if (!defined('ABSPATH')) {
    exit;
}

// 同じプラグインが別のフォルダーで動いているときは、二重に読み込まない
if (defined('KSSCTB_VERSION')) {
    if (defined('WP_SANDBOX_SCRAPING')) {
        // 「有効化」を押したとき: 有効にせずに、次にすることを伝える
        wp_die(
            'Kashiwazaki SEO Schema Content Type Builder は、別のフォルダーに入っているものが、すでに有効になっています。プラグインの一覧でそちらを無効化してから、もう一度「有効化」を押してください。設定は消えません。',
            '有効化できませんでした',
            array('response' => 200, 'back_link' => true)
        );
    }
    return;
}

define('KSSCTB_VERSION', '1.0.4');
define('KSSCTB_PLUGIN_FILE', __FILE__);
define('KSSCTB_PLUGIN_DIR', plugin_dir_path(__FILE__));
define('KSSCTB_PLUGIN_URL', plugin_dir_url(__FILE__));

require_once KSSCTB_PLUGIN_DIR . 'includes/class-fields.php';
require_once KSSCTB_PLUGIN_DIR . 'includes/class-settings.php';
require_once KSSCTB_PLUGIN_DIR . 'includes/class-schema-generator.php';
require_once KSSCTB_PLUGIN_DIR . 'includes/class-frontend.php';
require_once KSSCTB_PLUGIN_DIR . 'includes/class-form.php';
require_once KSSCTB_PLUGIN_DIR . 'includes/class-preview.php';
require_once KSSCTB_PLUGIN_DIR . 'includes/class-admin.php';
require_once KSSCTB_PLUGIN_DIR . 'includes/class-post-box.php';
require_once KSSCTB_PLUGIN_DIR . 'includes/class-main.php';

KSSCTB_Main::get_instance();
