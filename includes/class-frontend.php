<?php
/**
 * ページへの出力
 */
if (!defined('ABSPATH')) {
    exit;
}

class KSSCTB_Frontend {
    const PLACE = '<!-- Kashiwazaki SEO Schema Content Type Builder -->';

    private static $instance = null;
    private $result = array('json' => '', 'reason' => 'テーマかほかのプラグインが、このプラグインの出力を止めています。', 'notes' => array());
    private $is_made_first = false;
    private $is_kept = false;
    private $page = array();
    private $query = null;
    private $html = '';
    private $original = '';

    public static function get_instance() {
        if (null === self::$instance) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    private function __construct() {
        add_filter('template_include', array($this, 'prepare'), PHP_INT_MAX);
        add_action('wp_head', array($this, 'output_schema'), 5);
    }

    /**
     * 読み込むテンプレートを見て、構造化データを作る時を決める
     *
     * 本文から作る内容は、ページに表示された文だけにするので、本文を使う記事では、ページを表示し終わるところで作る。
     * ブロックのテンプレートは、<head> より先に、ページの中身の HTML を作り終えているので、待たない。
     */
    public function prepare($template) {
        KSSCTB_Schema_Generator::get_instance()->set_template($template);
        $this->is_made_first = $template === ABSPATH . WPINC . '/template-canvas.php';
        if (!$this->is_made_first && KSSCTB_Schema_Generator::get_instance()->uses_content()) {
            // WordPress に、ページの内容をためておいてもらう（6.9 から。ブラウザーに送る前に、<head> に書き足せる）
            $this->put_later();
            // 6.8 までは、ここでためて、ページを表示し終わったところで、WordPress に送ってもらう（wp_ob_end_flush_all()）
            $this->is_kept = !function_exists('wp_start_template_enhancement_output_buffer') && ob_start();
        }
        return $template;
    }

    private function put_later() {
        add_filter('wp_template_enhancement_output_buffer', array($this, 'put_in_head'), PHP_INT_MIN, 2);
    }

    /**
     * <head> に出力する（ページの内容をためているときは、ページの終わりで作る）
     *
     * サイトの決まりで、ページの内容をためないときは、本文が画面に出たかを確かめられないので、本文から作る内容を出さない。
     */
    public function output_schema() {
        $generator = KSSCTB_Schema_Generator::get_instance();
        $html = '';
        if ($generator->uses_content()) {
            if ($this->is_made_first && isset($GLOBALS['template_html'])) {
                // template-canvas.php が、このあと、そのまま表示する HTML
                $html = (string) $GLOBALS['template_html'];
            } elseif ($this->is_kept || $this->is_page_kept()) {
                $this->wait_for_end();
                return;
            }
        }
        $this->print_schema($generator->generate_for_current_page($html));
    }

    private function wait_for_end() {
        // 開く記事や、読み込むテンプレートを、ほかのプログラムがあとから変えたときは、まだ用意をしていない
        $this->put_later();
        KSSCTB_Schema_Generator::get_instance()->read_first_excerpt();
        // ページの終わりまでに、テーマが、表示中の記事を別の記事に変えることがある
        $this->page = array('wp_query' => $GLOBALS['wp_query'], 'post' => $GLOBALS['post']);
        $this->query = clone $GLOBALS['wp_query'];
        // ページの終わりで作る。wp_footer() を呼ばないテーマでは、ページを表示し終わってから（ためた分を、だれかが送る前に）
        add_action('wp_footer', array($this, 'output_schema_at_end'), PHP_INT_MAX);
        add_action('shutdown', array($this, 'output_schema_at_end'), PHP_INT_MIN);
        // <head> に入れられなかった分は、ページのあとに出す（WordPress が、ためた分を送るのは 1）
        add_action('shutdown', array($this, 'output_rest'), 2);
        if ($this->is_page_kept()) {
            echo self::PLACE; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- 決まった文字
        }
    }

    public function output_schema_at_end() {
        if (!$this->page) {
            return;
        }
        // ここまでに表示した内容。テーマなどが、ページの一部だけを別にためている間は分からないので、表示し終わるまで待つ
        $html = stristr((string) ob_get_contents(), '</head>');
        if ($html === false && current_filter() === 'wp_footer') {
            return;
        }
        $page = $this->page;
        $this->page = array();
        // 同じ問い合わせを、テーマが、別の記事を取り出すのに使い回したときは、<head> の時の写しを使う
        if ($page['wp_query']->query !== $this->query->query || $page['wp_query']->get_queried_object_id() !== $this->query->get_queried_object_id()) {
            $page['wp_query'] = $this->query;
        }
        // 本文のあとの処理が、表示中の記事を別の記事に変えたままにしていることがある
        $now = $this->switch_page($page);
        $post = $GLOBALS['post'];
        if (method_exists('WP_Query', 'generate_postdata')) {
            $data = $GLOBALS['wp_query']->generate_postdata($post);
        } else {
            // 5.1 までの WordPress では、記事の番号と書いた人だけをそろえる
            $data = $post ? array('id' => $post->ID, 'authordata' => get_userdata($post->post_author)) : array();
        }
        $now += $this->switch_page($data ? $data : array());
        ob_start();
        $this->print_schema(KSSCTB_Schema_Generator::get_instance()->generate_for_current_page((string) $html));
        $this->html = (string) ob_get_clean();
        $this->switch_page($now);
        if (!$this->is_page_kept()) {
            $this->output_rest();
        }
    }

    /**
     * 表示中の問い合わせと記事（書いた人・分けたページの番号なども）を差し替えて、差し替える前の値を返す
     */
    private function switch_page($values) {
        $before = array();
        foreach ($values as $name => $value) {
            $before[$name] = isset($GLOBALS[$name]) ? $GLOBALS[$name] : null;
            $GLOBALS[$name] = $value; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- 作ったあとで元に戻す
        }
        return $before;
    }

    /**
     * <head> に入らなかった構造化データを、その場に出す
     */
    public function output_rest() {
        echo $this->html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- print_schema() の出力
        $this->html = '';
    }

    /**
     * いま、WordPress が、ページの内容をためているか（6.9 から）
     */
    private function is_page_kept() {
        return did_action('wp_template_enhancement_output_buffer_started') && !did_filter('wp_template_enhancement_output_buffer');
    }

    /**
     * ページの終わりで作った構造化データを、<head> の中の印の所に入れる
     */
    public function put_in_head($page, $original) {
        if (!$this->query) {
            // 待たずに <head> に出力した
            return $page;
        }
        $this->original = $original;
        // 送る内容が決まったことは、ほかのプログラムの処理が途中で止まっても分かるように、「all」で先に知る
        add_action('all', array($this, 'check_sent'), PHP_INT_MIN);
        $at = strpos($page, self::PLACE);
        if ($at !== false) {
            return substr_replace($page, $this->html, $at, strlen(self::PLACE));
        }
        // 印が無いのは、ほかのプログラムが HTML のコメントを消したとき。<body> の終わりに入れる
        $at = strripos($page, '</body>');
        return $at === false ? $page . $this->html : substr_replace($page, $this->html, $at, 0);
    }

    /**
     * 書き足したページが送られるときは、ページのあとに出さない
     *
     * ほかのプログラムの処理が途中で止まると、WordPress は、書き足す前のページを送る。そのときは、ページのあとに出す（output_rest()）。
     * ほかのプログラムが、書き足したページから構造化データを取り除いたときは、ほかの所にも出さない。
     */
    public function check_sent($hook, $page = null) {
        if ($hook === 'wp_finalized_template_enhancement_output_buffer' && $page !== $this->original) {
            $this->html = '';
        }
    }

    private function print_schema($result) {
        $settings = KSSCTB_Settings::get_instance();
        $json = $result['schema'] ? (string) KSSCTB_Schema_Generator::to_json($result['schema']) : '';
        if ($result['schema'] && $json === '') {
            $result['reason'] = 'JSON にできなかったので、出力しませんでした。' . json_last_error_msg();
        }
        $this->result = array('json' => $json, 'reason' => $result['reason'], 'notes' => $result['notes']);

        if ($settings->get_general('enable_debug_log')) {
            $this->write_log($result, $json);
        }
        if ($json !== '') {
            echo "\n<!-- Kashiwazaki SEO Schema Content Type Builder - Structured Data -->\n";
            echo '<script type="application/ld+json" class="kssctb-schema">' . "\n";
            echo $json . "\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- JSON_HEX_TAG で < と > を置き換え済み
            echo '</script>' . "\n";
            echo "<!-- /Kashiwazaki SEO Schema Content Type Builder -->\n";
        }
        // 「出力の確認」のときは、設定画面が読み取る結果を、続けて出す
        KSSCTB_Preview::print_result($this->result);
    }

    private function write_log($result, $json) {
        $path = isset($_SERVER['REQUEST_URI']) ? (string) wp_parse_url(esc_url_raw(wp_unslash($_SERVER['REQUEST_URI'])), PHP_URL_PATH) : '';
        $message = $result['reason'];
        if ($json !== '') {
            $nodes = isset($result['schema']['@graph']) ? $result['schema']['@graph'] : array($result['schema']);
            $message = implode(' + ', array_filter(wp_list_pluck($nodes, '@type'), 'is_string')) . ' を出力しました。' . implode('', $result['notes']);
        }
        error_log('Kashiwazaki SEO Schema Content Type Builder: ' . $path . ' ' . $message); // phpcs:ignore WordPress.PHP.DevelopmentFunctions -- 「動作の記録」をオンにしたときだけ書く
    }
}
