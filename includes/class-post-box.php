<?php
/**
 * 記事の編集画面に出す「記事の分野」の欄
 */
if (!defined('ABSPATH')) {
    exit;
}

class KSSCTB_Post_Box {
    const META_KEY = '_kssctb_article_section';
    const FIELD = 'kssctb_article_section';
    const NONCE = 'kssctb_post_box';

    private static $instance = null;

    public static function get_instance() {
        if (null === self::$instance) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    private function __construct() {
        add_action('add_meta_boxes', array($this, 'add_box'), 10, 2);
        add_action('save_post', array($this, 'save'), 10, 2);
    }

    /**
     * この記事に入れた分野（入れていないときは空）
     */
    public static function get_section($post_id) {
        $value = get_post_meta($post_id, self::META_KEY, true);
        return is_string($value) ? $value : '';
    }

    /**
     * 分野を出力するタイプ（Article・NewsArticle・BlogPosting）に選んである投稿タイプにだけ出す
     */
    public function add_box($post_type, $post) {
        $config = KSSCTB_Settings::get_instance()->get_config();
        if (!$post instanceof WP_Post || !isset($config['post_types'][$post_type]) || $config['post_types'][$post_type] === 'webpage') {
            return;
        }
        add_meta_box('kssctb-post-box', '記事の分野（構造化データ）', array($this, 'render'), $post_type, 'side', 'default');
    }

    public function render($post) {
        $sections = KSSCTB_Schema_Generator::get_instance()->get_default_sections($post);
        wp_nonce_field(self::NONCE, self::NONCE . '_nonce', false);
        ?>
        <p>
            <label class="screen-reader-text" for="<?php echo esc_attr(self::FIELD); ?>">記事の分野</label>
            <input type="text" class="widefat" id="<?php echo esc_attr(self::FIELD); ?>" name="<?php echo esc_attr(self::FIELD); ?>" value="<?php echo esc_attr(self::get_section($post->ID)); ?>" placeholder="例: 歯科医院のSEO" aria-describedby="<?php echo esc_attr(self::FIELD); ?>-help">
        </p>
        <p class="description" id="<?php echo esc_attr(self::FIELD); ?>-help">
            この記事だけの分野を入れます（articleSection）。いくつかあるときはカンマで区切ります。
            <?php if ($sections) : ?>
                空のときは「<?php echo esc_html(implode('」「', $sections)); ?>」を使います。
            <?php else : ?>
                空のときは出力しません。
            <?php endif; ?>
        </p>
        <?php
    }

    public function save($post_id, $post) {
        $nonce = isset($_POST[self::NONCE . '_nonce']) ? sanitize_key(wp_unslash($_POST[self::NONCE . '_nonce'])) : '';
        if (!isset($_POST[self::FIELD]) || !is_string($_POST[self::FIELD]) || !wp_verify_nonce($nonce, self::NONCE)) {
            return;
        }
        // 保存の途中で、ほかのプログラムが別の記事を保存したときは、その記事には入れない
        if (wp_is_post_revision($post_id) || wp_is_post_autosave($post_id) || !isset($_POST['post_ID']) || absint($_POST['post_ID']) !== $post_id || !current_user_can('edit_post', $post_id)) {
            return;
        }

        $error = '';
        $value = KSSCTB_Fields::sanitize('text', wp_unslash($_POST[self::FIELD]), $error); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- sanitize() で整える
        $value = $this->to_storable($value);
        if ($value === '') {
            delete_post_meta($post_id, self::META_KEY);
        } else {
            update_post_meta($post_id, self::META_KEY, wp_slash($value));
        }
    }

    /**
     * 文字コードが utf8mb4 ではないデータベースに保存できない文字（絵文字など）を取る。取らないと、全部が保存されない
     */
    private function to_storable($value) {
        global $wpdb;
        $stored = $wpdb->strip_invalid_text_for_column($wpdb->postmeta, 'meta_value', $value);
        return is_string($stored) ? trim($stored) : $value;
    }
}
