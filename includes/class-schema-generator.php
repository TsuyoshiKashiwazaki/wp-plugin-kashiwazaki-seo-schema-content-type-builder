<?php
/**
 * 構造化データ（JSON-LD）の組み立て
 */
if (!defined('ABSPATH')) {
    exit;
}

class KSSCTB_Schema_Generator {
    const BODY_LENGTH = 5000;
    const DESCRIPTION_LENGTH = 160;
    // ショートコードがあった所の印（HTML の文には無い文字）
    const GAP = "\x00";
    // HTML のタグ（" と ' で囲んだ値の中の > も読む）
    const TAG = '</?[a-zA-Z][^\s>/"\']*(?:[^>"\']++|"[^"]*+"|\'[^\']*+\')*+>';
    // 探すときに、はじめのタグの属性の中を見ないで、丸ごと読み飛ばす（引用符は、= のすぐ後ろにあるときだけ、値の囲み）
    const SKIP_TAG = '<[a-z](?:[^>=]++|=\s*+(?:"[^"]*+"|\'[^\']*+\'|))*+>(*SKIP)(*F)';
    // 自分で閉じる svg があった所の印（文を分けないタグ）
    const SVG_MARK = '<wbr class="kssctb-svg">';
    // 改行と、何も書いていない行
    const NEWLINE = '\r\n|\r|\n';
    const BLANK_LINE = '(?>\r\n|\r|\n)(?:[ \t]*(?>\r\n|\r|\n))+';
    // 行を分けるときに、タグのほかに区切りにするもの（あらい順）
    const BREAKS = array('', self::BLANK_LINE, self::NEWLINE);
    // 文の途中に置くタグ（行を分けない）
    const INLINE_TAGS = array(
        'a', 'abbr', 'acronym', 'b', 'bdi', 'bdo', 'big', 'cite', 'code', 'data', 'del', 'dfn', 'em', 'font', 'i', 'img', 'ins', 'kbd', 'mark', 'nobr',
        'picture', 'q', 'rp', 'rt', 'ruby', 's', 'samp', 'small', 'source', 'span', 'strike', 'strong', 'sub', 'sup', 'time', 'tt', 'u', 'var', 'wbr'
    );

    // 中身が画面に出ないタグ（部品と、動画・音声を使えないブラウザーのための案内）
    const UNSEEN_TAGS = 'template|video|audio';
    // 中に文が入らないタグ（終わりのタグが無い）
    const VOID_TAGS = 'area|base|br|col|embed|hr|img|input|link|meta|source|track|wbr';
    // 終わりのタグを省いた要素を、終わらせるタグ（HTML の仕様の決まり。ここに無い要素は、親の要素の終わりまで続く）
    const ENDED_BY = array(
        'p' => 'address|article|aside|blockquote|details|dialog|div|dl|fieldset|figcaption|figure|footer|form|h[1-6]|header|hgroup|hr|main|menu|nav|ol|p|pre|search|section|table|ul|li|d[td]|t[dhr]|tbody|tfoot',
        'li' => 'li', 'dt' => 'd[td]', 'dd' => 'd[td]', 'td' => 't[dhr]|tbody|tfoot', 'th' => 't[dhr]|tbody|tfoot', 'tr' => 'tr|tbody|tfoot',
        'thead' => 'tbody|tfoot', 'tbody' => 'tbody|tfoot'
    );

    // 画像のタグの、表示する画像の URL が入る属性（data- などが付くものは、画像をあとから読み込むプログラムが、src と srcset の代わりに使う）
    const IMAGE_ATTRIBUTES = array(
        'src', 'srcset', 'data-src', 'data-srcset', 'data-lazy-src', 'data-lazy-srcset', 'data-original', 'data-orig-src', 'data-lazy', 'data-breeze',
        'nitro-lazy-src', 'nitro-lazy-srcset'
    );

    private static $instance = null;
    private $settings;
    private $notes = array();
    private $page = array();
    private $origin = null;
    private $excerpts = array();
    private $first_excerpts = array();
    private $template = '';

    public static function get_instance() {
        if (null === self::$instance) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    private function __construct() {
        $this->settings = KSSCTB_Settings::get_instance();
    }

    /**
     * いま表示しているページの構造化データを作る
     *
     * @param string $page ページに表示された内容の HTML（記事の本文が画面に出たかを確かめる。分からないときは空）
     * @return array schema（出力しないときは null）・reason（出力しない理由）・notes（気をつける点）
     */
    public function generate_for_current_page($page = '') {
        $this->page = $page === '' ? array() : $this->read_page($page);
        $this->origin = null;
        $this->notes = array();
        $config = $this->settings->get_config();
        $schema = null;
        $reason = '';

        if (is_singular()) {
            $post = get_queried_object();
            $reason = $this->get_post_reason($post);
            if ($reason === '') {
                $schema = $this->build_post($post, $config['post_types'][$post->post_type]);
            }
        } elseif ((is_archive() || is_home()) && !is_search()) {
            $archive_type = $this->get_current_archive_type();
            if (!$archive_type || !in_array($archive_type, $config['archive_types'], true)) {
                $reason = 'この一覧ページは「出力しない」になっています。「出力するページ」で選べます。';
            } elseif ($archive_type === 'author' && $this->settings->get_general('author_archive_schema') === 'ProfilePage' && get_queried_object() instanceof WP_User) {
                $schema = $this->build_profile_page(get_queried_object());
            } else {
                $schema = $this->build_collection_page($archive_type);
            }
        } else {
            $reason = '検索結果や 404 などのページには出力しません。';
        }

        /**
         * 出力する直前の構造化データを変える（空の配列を返すと出力しない）
         *
         * @param array|null $schema JSON-LD にする配列
         */
        $filtered = apply_filters('kssctb_schema_output', $schema);
        if (empty($filtered) || !is_array($filtered)) {
            $reason = $schema === null ? $reason : 'ほかのプログラムが出力を止めています。';
            $filtered = null;
        }

        return array('schema' => $filtered, 'reason' => $reason, 'notes' => array_values(array_unique($this->notes)));
    }

    /**
     * このページを表示するのに使うテンプレート
     */
    public function set_template($template) {
        $this->template = (string) $template;
    }

    /**
     * いま開いたページの構造化データに、記事の本文を使うか（使うときは、本文が表示されてから作る）
     */
    public function uses_content() {
        $post = get_queried_object();
        if (!is_singular() || is_embed() || $this->get_post_reason($post) !== '') {
            return false;
        }
        // 抜粋を変えるほかのプログラムがあるときは、使える抜粋が残るかがまだ分からないので、本文も使えるようにしておく
        $filters = isset($GLOBALS['wp_filter']['get_the_excerpt']) ? $GLOBALS['wp_filter']['get_the_excerpt']->callbacks : array();
        $is_changed = has_filter('wp_trim_excerpt') || array_diff_key(array_reduce($filters, 'array_merge', array()), array('wp_trim_excerpt' => true));
        $config = $this->settings->get_config();
        return $is_changed || $this->needs_content($post, $config['post_types'][$post->post_type]);
    }

    /**
     * 本文から作る内容があるか（WebPage で、抜粋とアイキャッチ画像がある記事には、無い）
     */
    private function needs_content($post, $type) {
        return $type !== 'webpage' || $this->to_text(strip_shortcodes($post->post_excerpt)) === '' || !$this->get_attachment_image(get_post_thumbnail_id($post));
    }

    /**
     * この記事に出力しない理由（出力するときは空）
     */
    private function get_post_reason($post) {
        $config = $this->settings->get_config();
        if ($post instanceof WP_Post && $post->post_type === 'attachment') {
            return 'メディアのページには出力しません。';
        }
        if (!$post instanceof WP_Post || !$this->is_public_status($post->post_status)) {
            return '公開していないページには出力しません。';
        }
        if (!isset($config['post_types'][$post->post_type])) {
            return 'この種類のページは「出力しない」になっています。「出力するページ」で選べます。';
        }
        return $post->post_password !== '' ? 'パスワード付きのページには出力しません。' : '';
    }

    private function is_public_status($status) {
        $object = get_post_status_object($status);
        return $object && $object->public;
    }

    /**
     * <script> の中にそのまま書ける JSON にする
     *
     * @return string|false
     */
    public static function to_json($schema) {
        return wp_json_encode(
            $schema,
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT | JSON_HEX_TAG | JSON_INVALID_UTF8_SUBSTITUTE
        );
    }

    /**
     * いま表示している一覧ページの種類
     */
    public function get_current_archive_type() {
        // ほかのプラグインが作る一覧ページを先に確かめる
        $custom = apply_filters('kssctb_current_archive_type', false);
        return $custom ? (string) $custom : $this->get_core_archive_type();
    }

    private function get_core_archive_type() {
        if (is_category()) {
            return 'category';
        }
        if (is_tag()) {
            return 'post_tag';
        }
        if (is_author()) {
            return 'author';
        }
        if (is_date()) {
            return 'date';
        }
        if (is_tax()) {
            $term = get_queried_object();
            return $term instanceof WP_Term ? $term->taxonomy : '';
        }
        if (is_post_type_archive()) {
            return 'post_type_archive_' . $this->get_archive_post_type();
        }
        return is_home() ? 'home' : '';
    }

    private function get_archive_post_type() {
        $post_type = get_query_var('post_type');
        return (string) (is_array($post_type) ? reset($post_type) : $post_type);
    }

    /* ------------------------------------------------------------------
     * 投稿・固定ページ
     * ---------------------------------------------------------------- */

    private function build_post($post, $type) {
        $config = $this->settings->get_config();
        $values = $config['types'][$type]['values'];
        $types = KSSCTB_Fields::types();
        $url = get_permalink($post);
        $html = $this->get_shown_html($post);
        $body = $this->to_text($html, true);
        if ($body === '' && trim($post->post_content) !== '' && $this->needs_content($post, $type)) {
            $this->notes[] = $this->page
                ? '本文に、ページにそのまま表示された文がないので、本文から作る内容は出力されません。ショートコードや、表示するときに中身が決まるブロックが表示した文は、使いません。「抜粋」を書くと、説明として出力されます。'
                : 'このページでは、本文がページに表示されたかを確かめられなかったので、本文から作る内容は出力されません。テーマかほかのプラグインが、ページの内容をためずに送っています。「抜粋」を書くと、説明として出力されます。';
        }
        $dates = $this->get_dates($post);

        $schema = array(
            '@context' => 'https://schema.org',
            '@type' => $types[$type],
            '@id' => $url,
            ($type === 'webpage' ? 'name' : 'headline') => $this->to_text(get_the_title($post)),
            'description' => $this->get_description($post, $body),
            'image' => $this->get_images($post, $html),
            'datePublished' => $dates['published'],
            'dateModified' => $dates['modified']
        );
        foreach (KSSCTB_Fields::roles() as $role => $definition) {
            $schema[$definition['property']] = $this->build_role($role, $type, $post);
        }

        if ($type === 'webpage') {
            if ($values['enable_speakable']) {
                $selectors = KSSCTB_Fields::split_list($values['speakable_selector']);
                $schema['speakable'] = array(
                    '@type' => 'SpeakableSpecification',
                    'cssSelector' => $selectors ? $selectors : KSSCTB_Fields::split_list(KSSCTB_Fields::default_speakable_selector())
                );
            }
        } else {
            $sections = KSSCTB_Fields::split_list(KSSCTB_Post_Box::get_section($post->ID));
            $schema['articleSection'] = $this->one_or_list($sections ? $sections : $this->get_default_sections($post));
            if ($type === 'article' && $values['include_article_body']) {
                $schema['articleBody'] = $this->cut($body, self::BODY_LENGTH, '...');
            }
            if ($type === 'blogposting' && $values['enable_comments']) {
                $schema['commentCount'] = (int) $post->comment_count;
            }
            $schema['wordCount'] = $this->count_words($body);
            $schema['keywords'] = implode(', ', $this->get_term_names($post, false));
        }

        $breadcrumb = $this->build_breadcrumb($url, $this->get_post_trail($post, $url));
        if ($breadcrumb && $type === 'webpage') {
            $schema['breadcrumb'] = array('@id' => $breadcrumb['@id']);
        }
        $schema['url'] = $url;
        if ($type !== 'webpage') {
            $schema['mainEntityOfPage'] = array('@type' => 'WebPage', '@id' => $url);
        }
        $schema['inLanguage'] = get_bloginfo('language');

        return $this->join($this->remove_empty($schema), $breadcrumb);
    }

    /**
     * 記事に分野を入れていないときに使う分野（Article の設定に入れた分野か、カテゴリーの名前）
     */
    public function get_default_sections($post) {
        $config = $this->settings->get_config();
        $is_article = isset($config['post_types'][$post->post_type]) && $config['post_types'][$post->post_type] === 'article';
        $sections = $is_article ? KSSCTB_Fields::split_list($config['types']['article']['values']['article_section']) : array();
        return $sections ? $sections : $this->get_term_names($post, true);
    }

    private function get_dates($post) {
        $published = $this->to_iso(get_the_date('c', $post), get_post_time('c', false, $post));
        $modified = $this->to_iso(get_the_modified_date('c', $post), get_post_modified_time('c', false, $post));
        // 予約投稿などで、更新日が公開日より前になっていることがある
        if (strtotime($modified) < strtotime($published)) {
            $modified = $published;
        }
        return array('published' => $published, 'modified' => $modified);
    }

    /**
     * 日付の表示を変えるプラグインがあっても、ISO 8601 の形で出す
     */
    private function to_iso($value, $default) {
        return is_string($value) && preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}(?:[+-]\d{2}:?\d{2}|Z)$/', $value) ? $value : (string) $default;
    }

    private function get_description($post, $body) {
        $excerpt = $this->get_excerpt($post);
        return $excerpt !== '' ? $excerpt : $this->cut(str_replace("\n", ' ', $body), self::DESCRIPTION_LENGTH);
    }

    /**
     * 記事に書いてある「抜粋」（無いときは空）
     */
    private function get_excerpt($post) {
        // 抜粋を変えるほかのプログラムを、何度も働かせない
        if (!isset($this->excerpts[$post->ID])) {
            $excerpt = $this->read_excerpt($post);
            if (isset($this->first_excerpts[$post->ID]) && $this->first_excerpts[$post->ID] !== $excerpt) {
                // ページの途中で変わったときは、画面に出ているほうを使う（どちらも出ていなければ、使わない）
                $texts = array_filter(array($this->first_excerpts[$post->ID], $excerpt), array($this, 'is_shown_text'));
                $excerpt = (string) reset($texts);
            }
            $this->excerpts[$post->ID] = $excerpt;
        }
        return $this->excerpts[$post->ID];
    }

    private function read_excerpt($post) {
        return has_excerpt($post) ? $this->to_text(strip_shortcodes(get_the_excerpt($post))) : '';
    }

    /**
     * <head> を出力する時の抜粋を読んでおく（ページの終わりで作る WebPage だけ。終わりまでに、ほかのプログラムが変えたかを見る）
     */
    public function read_first_excerpt() {
        $post = get_queried_object();
        $config = $this->settings->get_config();
        if (!$this->needs_content($post, $config['post_types'][$post->post_type])) {
            $this->first_excerpts[$post->ID] = $this->read_excerpt($post);
        }
    }

    private function is_shown_text($text) {
        $line = esc_html($text);
        return $text !== '' && $this->page && $this->has_line($line, current($this->to_keys(array($line))), 1);
    }

    /**
     * 保存してある本文のうち、ページに表示された部分の HTML
     *
     * 本文を、画面で 1 行に続いて見える部分ごとに分けて、ページの HTML に同じ行があるものだけを残す。
     * 非表示にしたブロック・会員だけに見せる部分・表示する時に中身を作るブロックのように、表示されなかった文は入らない。
     * ページの HTML が分からないときは、何も残さない。
     */
    private function get_shown_html($post) {
        if (!$this->page) {
            return '';
        }
        $html = (string) $post->post_content;
        if (function_exists('has_blocks') && has_blocks($html)) {
            $html = $this->join_blocks(parse_blocks($html));
        }
        // 見えない部分を先に除く（コメントの中に書いたショートコードは、働かない）
        $html = $this->remove_unseen($html);
        // 画像の説明（キャプション）は、だれにでも見えているので残す
        $html = $this->replace('/\[\/?(?:wp_)?caption(?:\s[^\]]*)?\]/', '', $html);
        $html = $this->clear_tags($this->mark_shortcodes($html));
        $used = array();
        return str_replace(self::GAP, '', $this->join_shown($html, $used));
    }

    /**
     * 行のうち、表示されたものだけを、書いてある順につなぐ
     *
     * まず、タグだけで分けた行でくらべる。段落の中の改行は、空白と同じに見えるが、表示する時に、段落の区切りや <br> に変わることもあるので、
     * 同じ行が無いときは、何も書いていない行でも、それでも無いときは、改行でも分けて、くらべる。
     *
     * @param array $used 残した行の数（くらべるための形ごと）
     * @param int $level 分け方（BREAKS の番号）
     */
    private function join_shown($html, &$used, $level = 0) {
        list($lines, $breaks) = $this->split_lines($html, self::BREAKS[$level]);
        $keys = $this->to_keys($lines);
        $shown = '';
        foreach ($lines as $index => $line) {
            // 文が表示されなかった行は、画像だけを残す。画像は get_images() で確かめる
            if (!$this->is_shown_line($line, $keys[$index], $used)) {
                $next = $level + 1;
                while (isset(self::BREAKS[$next]) && !preg_match('/' . self::BREAKS[$next] . '/', $line)) {
                    $next++;
                }
                $line = isset(self::BREAKS[$next]) ? $this->join_shown($line, $used, $next) : implode('', $this->get_image_tags($line));
            }
            $shown .= $line . (isset($breaks[$index]) ? $breaks[$index] : '');
        }
        return $shown;
    }

    /**
     * 画像のタグ
     */
    private function get_image_tags($html) {
        preg_match_all('#' . self::TAG . '#', $html, $tags);
        return preg_grep('/^<img\s/i', $tags ? $tags[0] : array());
    }

    /**
     * この行が、ページに表示されたか
     */
    private function is_shown_line($line, $key, &$used) {
        if (strpos($line, self::GAP) !== false) {
            // ショートコードをはさむ行は、前後の文をそれぞれ確かめる
            return $this->has_pieces($line) || array_filter($this->change_letters($line), array($this, 'has_pieces'));
        }
        if ($key === '') {
            // 文が無い行（画像だけの行など）は、そのまま残す。画像は get_images() で確かめる
            return true;
        }
        // 同じ文の行は、表示された数までしか残さない（同じ文を、見えている所と隠した所の両方に書いた記事）
        $number = isset($used[$key]) ? $used[$key] + 1 : 1;
        $is_shown = $this->has_line($line, $key, $number);
        $used[$key] = $is_shown ? $number : $number - 1;
        return $is_shown;
    }

    /**
     * ブロックに書いてある HTML を、書いてある順につなぐ
     */
    private function join_blocks($blocks) {
        // 記事・分類・コメントの一覧の、1 件ごとにくり返す形と、一覧が空のときだけ出る文、メニューは、記事の文ではない
        $lists = array('core/post-template', 'core/term-template', 'core/query-no-results', 'core/comment-template', 'core/navigation');
        $html = '';
        foreach ($blocks as $block) {
            if (in_array($block['blockName'], $lists, true) && WP_Block_Type_Registry::get_instance()->is_registered($block['blockName'])) {
                continue;
            }
            $index = 0;
            foreach ($block['innerContent'] as $chunk) {
                if (is_string($chunk)) {
                    $html .= $chunk;
                } elseif (isset($block['innerBlocks'][$index])) {
                    $html .= $this->join_blocks(array($block['innerBlocks'][$index]));
                    $index++;
                }
            }
        }
        return $html;
    }

    /**
     * ショートコードを、印に置き換える（表示する時に、別の文に変わる）
     */
    private function mark_shortcodes($html) {
        global $shortcode_tags;
        if (strpos($html, '[') === false || empty($shortcode_tags) || !is_array($shortcode_tags)) {
            return $html;
        }
        $result = preg_replace_callback('/' . get_shortcode_regex() . '/', array($this, 'mark_shortcode'), $html);
        return null === $result ? $html : $result;
    }

    /**
     * リンク先など、タグの中にあるショートコードの印を消す（文を分けない）
     */
    private function clear_tags($html) {
        $result = preg_replace_callback('#' . self::TAG . '#', function ($match) {
            return str_replace(self::GAP, '', $match[0]);
        }, $html);
        return null === $result ? $html : $result;
    }

    private function mark_shortcode($match) {
        // [[名前]] は、[名前] という文字として表示される
        return $match[1] === '[' && $match[6] === ']' ? substr($match[0], 1, -1) : $match[1] . self::GAP . $match[6];
    }

    /**
     * 画面に見えない部分（コメント・スクリプト・スタイル・フォームの部品などの中身と、hidden 属性で隠した要素）を除く
     *
     * CSS で隠してある文は、残す（「続きを読む」のボタンの中のように、だれでも開いて読める文と、見分けられない）。
     */
    private function remove_unseen($html) {
        // 前から順に見る（スクリプトの中の「<!--」は、コメントの始まりではない）
        $html = $this->replace('@<!--.*?-->|<(script|style)(?=[\s/>])[^>]*>.*?</\1>|' . self::SKIP_TAG . '@si', '', $html);
        // 「/>」で自分で閉じる svg は、それだけで 1 つの要素（後ろにある </svg> と組にしない）。前後の文字は、タグをはさんで続いているままにする
        $html = $this->replace('#<svg(?:\s(?:[^>"\'=/]++|/(?!>)|=\s*+(?:"[^"]*+"|\'[^\']*+\'|[^\s"\'>]++))*+)?/>|' . self::SKIP_TAG . '#i', self::SVG_MARK, $html);
        $html = $this->replace('#<(noscript|svg|iframe|textarea|select)(?=[\s/>])[^>]*>.*?</\1>|' . self::SKIP_TAG . '#is', ' ', $html);
        $parts = preg_match('/\shidden[\s=>\/]|<(?:' . self::UNSEEN_TAGS . ')\b/i', $html) ? preg_split('#(' . self::TAG . ')#', $html, -1, PREG_SPLIT_DELIM_CAPTURE) : null;
        if (!is_array($parts)) {
            return $html;
        }

        // はじめのタグと、終わりのタグを組にする
        $open = array();
        $ends = array();
        foreach ($parts as $index => $part) {
            if ($index % 2 && preg_match('#^<(/?)([^\s>/]+)#', strtolower($part), $tag)) {
                if ($tag[1] === '') {
                    $open[$tag[2]][] = $index;
                } elseif (!empty($open[$tag[2]])) {
                    $ends[array_pop($open[$tag[2]])] = $index;
                }
            }
        }

        $starts = array_flip($ends);

        $kept = '';
        for ($index = 0; $index < count($parts); $index++) {
            // タグの名前は、全部が同じときだけ、同じ要素とみなす
            $name = $index % 2 ? preg_replace('#^<([^\s>/]+).*$#s', '$1', strtolower($parts[$index])) : '';
            if ($index % 2 === 0 || !$this->is_hidden_tag($name, $parts[$index])) {
                $kept .= $parts[$index];
                continue;
            }
            // 前後の行がつながらないように、同じ名前の空の要素にする
            $kept .= "<$name></$name>";
            if (isset($ends[$index])) {
                $index = $ends[$index];
            } elseif (!preg_match('/^(?:' . self::VOID_TAGS . ')$/', $name)) {
                // 終わりのタグを省いてあるとき（<p> や <li> など）は、それを終わらせるタグか、親の要素の終わりの、前まで
                $ending = '#^<(?:' . (isset(self::ENDED_BY[$name]) ? self::ENDED_BY[$name] : '(?!)') . ')[\s>/]#i';
                for ($next = $index + 2; isset($parts[$next]); $next += 2) {
                    if (isset($starts[$next]) ? $starts[$next] < $index : preg_match($ending, $parts[$next])) {
                        break;
                    }
                    $next = isset($ends[$next]) ? $ends[$next] : $next;
                }
                $index = $next - 1;
            }
        }
        return $kept;
    }

    /**
     * hidden 属性で隠した要素の、はじめのタグか（あとから開くものは除く）
     *
     * あとから開くもの: タブの中身・ブラウザーの検索で開くもの・WordPress の仕組みで開くもの。
     * ページの全体（body）を隠してあるときは、JavaScript が、読み込みのあとで表示する。
     */
    private function is_hidden_tag($name, $tag) {
        if (in_array($name, explode('|', self::UNSEEN_TAGS), true)) {
            return true;
        }
        if ($name === 'body' || stripos($tag, 'hidden') === false || !preg_match_all('/\s([^\s=>"\'\/]+)(?:\s*=\s*("[^"]*"|\'[^\']*\'|[^\s"\'>]+))?/', $tag, $matches, PREG_SET_ORDER)) {
            return false;
        }
        $values = array();
        foreach ($matches as $match) {
            $values += array(strtolower($match[1]) => isset($match[2]) ? strtolower(trim($match[2], "\"' ")) : '');
        }
        return isset($values['hidden']) && $values['hidden'] !== 'until-found' && !isset($values['data-wp-bind--hidden'])
            && !(isset($values['role']) && $values['role'] === 'tabpanel');
    }

    /**
     * HTML を、画面で 1 行に続いて見える部分ごとに分ける
     *
     * 区切りは、文の途中に置くタグ（リンク・強調・画像など）のほかのタグ。
     *
     * @param string $break タグのほかに、区切りにするもの（BREAKS の 1 つ）
     * @return array 行の並びと、それぞれの行のあとにあった区切りの並び
     */
    private function split_lines($html, $break) {
        $parts = preg_split('#(' . ($break === '' ? '' : $break . '|') . self::TAG . ')#', $html, -1, PREG_SPLIT_DELIM_CAPTURE);
        $lines = array('');
        $breaks = array();
        foreach (is_array($parts) ? $parts : array($html) as $index => $part) {
            if ($index % 2 && !(preg_match('#^</?([a-zA-Z][a-zA-Z0-9]*)#', $part, $tag) && in_array(strtolower($tag[1]), self::INLINE_TAGS, true))) {
                $breaks[] = $part;
                $lines[] = '';
            } else {
                $lines[count($lines) - 1] .= $part;
            }
        }
        return array($lines, $breaks);
    }

    /**
     * 行をくらべるための形（タグと空白を除く）にする
     *
     * 表示する時に、リンクなどのタグが足されても、同じ行と分かる。文字は、記号も含めて、1 文字でも違えば別の行。
     *
     * @param array $lines HTML の行の並び
     * @return array 同じ並びの、くらべるための形（文が無い行は、空）
     */
    private function to_keys($lines) {
        $texts = array();
        foreach ($lines as $index => $line) {
            // 改行は、下で行の区切りに使う
            $texts[$index] = strtr(html_entity_decode(strip_tags($line), ENT_QUOTES | ENT_HTML5, 'UTF-8'), "\n", ' ');
        }
        $keys = array();
        foreach ($texts as $index => $text) {
            $key = preg_replace('/\s+/u', '', $text);
            $keys[$index] = is_string($key) ? $key : (string) preg_replace('/\s+/', '', $text);
        }
        return $keys;
    }

    /**
     * ページの HTML を、行ごとにくらべられる形にする
     */
    private function read_page($html) {
        $html = $this->remove_unseen($html);
        list($lines) = $this->split_lines($html, self::BLANK_LINE);
        $keys = array_filter($this->to_keys($lines), 'strlen');
        // どの分け方で保存した行をくらべても見つかるように、ほかの分け方の行も数える
        $counts = $keys;
        foreach (array('', self::NEWLINE) as $break) {
            list($rows) = $this->split_lines($html, $break);
            $counts = array_merge($counts, array_diff($this->to_keys($rows), $keys, array('')));
        }
        return array('html' => $html, 'keys' => $keys, 'counts' => array_count_values($counts), 'text' => "\n" . implode("\n", $keys) . "\n");
    }

    /**
     * この行が、ページにあるか
     *
     * @param int $number 同じ文の行の、何個目か
     */
    private function has_line($line, $key, $number) {
        $counts = $this->page['counts'];
        if (isset($counts[$key]) && $counts[$key] >= $number) {
            return true;
        }
        foreach ($this->to_keys($this->change_letters($line)) as $other) {
            if (isset($counts[$other]) && $counts[$other] >= $number) {
                return true;
            }
        }
        return false;
    }

    /**
     * WordPress が、表示する時に文字を置き換えた形（引用符の向き・数字の間の x を ×・:D を絵文字・Wordpress を WordPress など）
     *
     * @return array 自分で閉じる svg があった所（SVG_MARK）を区切りにした形と、その svg を、ほかのプログラムが先に除いたときの形
     */
    private function change_letters($line) {
        $lines = array_unique(array($line, str_replace(self::SVG_MARK, '', $line)));
        foreach ($lines as $index => $line) {
            // 引用符などは、ショートコードの前後を、別々の文として置き換える（タグの前後と同じ）
            $line = str_replace('<kssctb-gap>', self::GAP, wptexturize(str_replace(self::GAP, '<kssctb-gap>', $line)));
            // 行のはじめの言葉も、タグの後ろにあるものとして置き換わる
            $lines[$index] = capital_P_dangit('<i>' . convert_smilies($line));
        }
        return $lines;
    }

    /**
     * ショートコードをはさむ行の、ショートコードの前後の文が、ページに、この順であるか
     *
     * 前の文は行のはじめに、後ろの文は行の終わりにあるものだけを見る（ほかの行の途中にある、同じ言葉と見分ける）。
     * 何も書いていない行もはさむときは、1 行の中に全部があるときだけ（いくつかの段落に分かれるときは、分けてから見る）。
     */
    private function has_pieces($line) {
        $pieces = array_values($this->to_keys(explode(self::GAP, $line)));
        $texts = preg_match('/' . self::BLANK_LINE . '/', $line) ? preg_replace('/^.*$/s', "\n$0\n", $this->page['keys']) : array($this->page['text']);
        foreach ($texts as $text) {
            $at = 0;
            foreach ($pieces as $number => $piece) {
                $words = ($number === 0 ? "\n" : '') . $piece . ($number === count($pieces) - 1 ? "\n" : '');
                $at = $at === false || $piece === '' ? $at : strpos($text, $words, $at);
                $at = $at === false || $piece === '' ? $at : $at + strlen(rtrim($words, "\n"));
            }
            if ($at !== false) {
                return true;
            }
        }
        return false;
    }

    /**
     * この画像の URL（ページに表示されていないときと、ページの内容が分からないときは、空）
     *
     * 住所（? の後ろも）が同じものだけを、同じ画像とみなす。http と https の違いと、WebP などに変えた名前（read_images()）は、同じ画像とする。
     */
    private function get_shown_image($src) {
        if (!$this->page) {
            return '';
        }
        if (!isset($this->page['images'])) {
            $this->page['images'] = $this->read_images($this->page['html']);
        }
        // 確かめた URL を、そのまま返す（もう一度 to_absolute_url() を通すと、ほかのプログラムが別の URL にすることがある）
        $url = $this->to_full_url($src, 'https?://');
        return isset($this->page['images'][$this->to_image_key($url)]) ? $url : '';
    }

    /**
     * HTML の中の、画像として表示する URL（くらべるための形を、配列のキーにする）
     *
     * 画像のタグと、picture の source の IMAGE_ATTRIBUTES（動画と音声の source は、先に除いてある）。CSS の背景・説明（alt・title）・リンクの行き先にある URL は、画像とみなさない。
     */
    private function read_images($html) {
        preg_match_all('#' . self::TAG . '#', $html, $tags);
        $urls = array();
        // 名前の終わりまで見る（<img-…> のような、サイトが作った要素は、画像ではない）
        foreach (preg_grep('#^<(?:img|amp-img|source)[\s/>]#i', $tags ? $tags[0] : array()) as $tag) {
            $is_source = stripos($tag, '<source') === 0;
            preg_match_all('/\s([^\s=>"\'\/]+)\s*=\s*("[^"]*"|\'[^\']*\'|[^\s"\'>]+)/', $tag, $attributes, PREG_SET_ORDER);
            foreach ($attributes ? $attributes : array() as $attribute) {
                $name = strtolower($attribute[1]);
                // 値を囲む引用符だけを外して、実体参照を戻す
                $value = html_entity_decode(preg_replace('/^(["\'])(.*)\1$/s', '$2', $attribute[2]), ENT_QUOTES | ENT_HTML5, 'UTF-8');
                if (in_array($name, self::IMAGE_ATTRIBUTES, true) && (!$is_source || substr($name, -6) === 'srcset')) {
                    // srcset は、URL と幅の並び。URL の終わりのカンマは、区切り
                    $urls = array_merge($urls, substr($name, -3) === 'set' ? preg_replace('/,+$/', '', preg_split('/,\s+|\s+(?:[\d.]+[wxh]\s*,?\s*)?/', trim($value))) : array(trim($value)));
                }
            }
        }
        $keys = array();
        foreach ($urls as $url) {
            // // から始まる住所は、http か https かが決まらないだけなので、くらべるためには使う
            $key = $this->to_image_key($this->to_full_url($url, '(?:https?:)?//'));
            $keys[$key] = true;
            // 表示する時に、形式を変えた名前（photo.jpg.webp・photo-jpg.webp・photo.webp など）に替えるサイトがある
            if (preg_match('/^(.+)\.(?:webp|avif)(\?.*)?$/i', $key, $match)) {
                $query = isset($match[2]) ? $match[2] : '';
                $keys[preg_replace('/-(?=(?:jpe?g|png|gif)$)/i', '.', $match[1]) . $query] = true;
                foreach (array('jpg', 'jpeg', 'png', 'gif', 'JPG', 'JPEG', 'PNG', 'GIF') as $type) {
                    $keys[$match[1] . '.' . $type . $query] = true;
                }
            }
        }
        return $keys;
    }

    /**
     * to_absolute_url() の値を、くらべるための形（http と https の違いを除いた形）にする
     */
    private function to_image_key($url) {
        return preg_replace('#^https?:#i', '', $url);
    }

    /**
     * HTML を、画面に見えているとおりの文字にする
     */
    private function to_text($html, $keep_lines = false) {
        $html = $this->replace('#<br\s*/?>|</(?:p|div|li|h[1-6]|tr|t[dh]|d[td]|blockquote|pre|figure|figcaption|section|article|table)>#i', '$0' . "\n", $this->remove_unseen((string) $html));
        $text = html_entity_decode(wp_strip_all_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = str_replace(array("\xC2\xA0", "\r"), array(' ', "\n"), $text);
        if ($keep_lines) {
            $text = $this->replace('/[ \t]+/', ' ', $text);
            $text = $this->replace('/ ?\n[ \n]*/', "\n", $text);
        } else {
            $text = $this->replace('/\s+/', ' ', $text);
        }
        return trim($text);
    }

    /**
     * 正規表現の処理に失敗したときは、元の文字をそのまま返す
     */
    private function replace($pattern, $replacement, $text) {
        $result = preg_replace($pattern, $replacement, $text);
        return null === $result ? $text : $result;
    }

    private function cut($text, $length, $suffix = '') {
        return mb_strlen($text, 'UTF-8') > $length ? rtrim(mb_substr($text, 0, $length, 'UTF-8')) . $suffix : $text;
    }

    /**
     * 単語の数
     *
     * 日本語は、続いている漢字・ひらがな・カタカナをそれぞれ 1 語と数える。
     */
    private function count_words($text) {
        // 文字の範囲で書く。\p{Han} などは、PHP の版によって「。」や「「」にも一致する
        $kanji = '\x{3005}-\x{3007}\x{3400}-\x{4DBF}\x{4E00}-\x{9FFF}\x{F900}-\x{FAFF}\x{20000}-\x{3FFFF}';
        $hiragana = '\x{3041}-\x{309F}\x{30FC}';
        $katakana = '\x{3099}-\x{309C}\x{30A1}-\x{30FA}\x{30FC}-\x{30FF}\x{31F0}-\x{31FF}\x{FF66}-\x{FF9F}';
        $letters = '(?:(?![' . $kanji . $hiragana . $katakana . '])[\p{L}\p{M}\p{N}])+';
        return (int) preg_match_all(
            '/[' . $kanji . ']+|[' . $hiragana . ']+|[' . $katakana . ']+|' . $letters . '(?:[\'’\-]' . $letters . ')*/u',
            (string) $text,
            $matches
        );
    }

    /**
     * 記事の分野（カテゴリー）か、キーワード（タグ）の名前
     */
    private function get_term_names($post, $hierarchical) {
        $names = array();
        foreach ($this->get_post_terms($post, $hierarchical) as $term) {
            $names[] = $this->to_text($term->name);
        }
        return array_values(array_unique(array_filter($names, 'strlen')));
    }

    private function get_post_terms($post, $hierarchical) {
        $default = $hierarchical ? 'category' : 'post_tag';
        $taxonomies = get_object_taxonomies($post, 'objects');
        if (isset($taxonomies[$default])) {
            $terms = $hierarchical ? get_the_category($post->ID) : get_the_tags($post->ID);
            return is_array($terms) ? $terms : array();
        }
        foreach ($taxonomies as $taxonomy) {
            if ($taxonomy->public && !$taxonomy->_builtin && (bool) $taxonomy->hierarchical === $hierarchical) {
                $terms = get_the_terms($post, $taxonomy->name);
                if (is_array($terms) && $terms) {
                    return $terms;
                }
            }
        }
        return array();
    }

    /* ------------------------------------------------------------------
     * 画像
     * ---------------------------------------------------------------- */

    /**
     * アイキャッチ画像。無いときは、本文の画像を 3 枚まで
     */
    private function get_images($post, $html) {
        $image = $this->get_attachment_image(get_post_thumbnail_id($post));
        if ($image) {
            return $image;
        }

        $images = array();
        foreach ($this->get_image_tags($html) as $tag) {
            $src = $this->get_attribute($tag, 'src');
            $width = $this->get_attribute($tag, 'width');
            if (($width !== '' && is_numeric($width) && $width < 50) || stripos($src, 'data:') === 0) {
                continue;
            }
            // 番号 (wp-image-) は、差し替えた記事などで別の画像を指していることがあるので使わない
            $image = $this->get_shown_image($src);
            if ($image && !in_array($image, $images, true)) {
                $images[] = $image;
            }
            if (count($images) === 3) {
                break;
            }
        }
        if (empty($images)) {
            $this->notes[] = 'アイキャッチ画像も、構造化データに使える本文の画像も無いので、画像は出力されません。';
        }
        return $this->one_or_list($images);
    }

    /**
     * サイトの住所。ほかのプログラムが、読むたびに違う住所にすることがあるので、1 ページで 1 回だけ読む
     */
    private function get_site_origin() {
        if ($this->origin === null) {
            $this->origin = KSSCTB_Fields::site_origin();
        }
        return $this->origin;
    }

    private function get_attachment_image($attachment_id) {
        $source = $attachment_id ? wp_get_attachment_image_src($attachment_id, 'full') : false;
        $url = $source ? $this->to_absolute_url($source[0]) : '';
        if ($url === '') {
            return null;
        }
        return $this->remove_empty(array(
            '@type' => 'ImageObject',
            'url' => $url,
            'width' => (int) $source[1],
            'height' => (int) $source[2],
            'name' => $this->to_text(get_post_meta($attachment_id, '_wp_attachment_image_alt', true))
        ));
    }

    private function get_attribute($tag, $name) {
        if (!preg_match('/\s' . $name . '\s*=\s*(?:"([^"]*)"|\'([^\']*)\'|([^\s"\'>]+))/i', $tag, $match)) {
            return '';
        }
        return trim(html_entity_decode(end($match), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
    }

    /**
     * HTML に書いてある画像の住所（$start の形で始まらないものは、空）
     *
     * 「/a.jpg」「images/a.jpg」のような住所は、ページの base 要素で指す場所が変わるので、使わない。
     */
    private function to_full_url($url, $start) {
        return preg_match('#^' . $start . '#i', trim(str_replace(array("\t", "\n", "\r"), '', $url))) ? $this->to_absolute_url($url) : '';
    }

    /**
     * 「/wp-content/…」のような書き方も、https:// から始まる URL にする
     *
     * 「images/a.jpg」のような書き方は、開くページの住所によって別の住所になるので使わない。
     */
    private function to_absolute_url($url) {
        $url = str_replace(array("\t", "\n", "\r"), '', trim((string) $url));
        // esc_url() が消すか書き換える文字がある住所は、別の住所になるので使わない
        $unusable = '#%0[ad]|;//|[^a-z0-9\-~+_.?\#=!&;,/:%@$|*\'()\[\] \x80-\xff]#i';
        if ($url === '' || preg_match($unusable, $url)) {
            return '';
        }
        if (strpos($url, '//') === 0) {
            $url = (is_ssl() ? 'https:' : 'http:') . $url;
        } elseif ($url[0] === '/') {
            $url = $this->get_site_origin() . $url;
        } elseif (!preg_match('#^[a-z][a-z0-9+.\-]*:#i', $url)) {
            return '';
        }
        // 付けたサイトの住所に、その文字があることもある
        if (preg_match($unusable, $url)) {
            return '';
        }
        $url = esc_url_raw($url, array('http', 'https'));
        return KSSCTB_Fields::is_image_url($url) ? $url : '';
    }

    /* ------------------------------------------------------------------
     * 著者・発行者・スポンサー
     * ---------------------------------------------------------------- */

    private function build_role($role, $type, $post = null) {
        $roles = KSSCTB_Fields::roles();
        $label = $roles[$role]['label'];
        $value = $this->settings->get_role($type, $role);

        if ($value['kind'] === 'none') {
            return null;
        }
        if ($value['kind'] === 'Person') {
            $user_id = $value['user'];
            if (!$user_id && $role === 'author' && $post) {
                $user_id = (int) $post->post_author;
            }
            $person = $user_id ? $this->build_person($user_id, $this->get_person_overrides($role, $value)) : null;
            if (!$person) {
                $this->notes[] = $label . 'の人物が選ばれていないか、もう登録されていないので、' . $label . 'は出力されません。';
            }
            return $person;
        }

        $entity = $this->build_entity($value['kind'], $value[strtolower($value['kind'])]);
        if (!$entity) {
            $this->notes[] = $label . 'の名前が空なので、' . $label . 'は出力されません。';
        }
        return $entity;
    }

    /**
     * 人物プロフィールより優先して、この役割にだけ使う値
     */
    private function get_person_overrides($role, $value) {
        list($overrides) = $this->settings->split_person_values($role, $value);
        if ($role !== 'author' && !$value['contact']) {
            // 発行者・スポンサーには、選んだときだけ、人物プロフィールの住所と電話番号を使う
            $overrides += array_fill_keys(KSSCTB_Fields::private_person_keys(), '');
        }
        return $overrides;
    }

    /**
     * 人物
     *
     * @param int $user_id ユーザー ID
     * @param array $overrides この役割にだけ使う値
     * @param bool $real_photo_only 初期のアバターかもしれない画像を使わない
     */
    private function build_person($user_id, $overrides = array(), $real_photo_only = false) {
        $name = $this->to_text(get_the_author_meta('display_name', $user_id));
        if ($name === '') {
            return null;
        }
        $profile = array_merge($this->settings->get_person($user_id), $overrides);

        return $this->remove_empty(array(
            '@type' => 'Person',
            'name' => $name,
            'url' => KSSCTB_Fields::is_web_url($profile['profile_url']) ? $profile['profile_url'] : get_author_posts_url($user_id),
            'image' => $this->to_image_object($this->get_person_image($user_id, $profile['profile_image'], $real_photo_only)),
            'jobTitle' => $profile['job_title'],
            'worksFor' => $profile['works_for'] === '' ? null : array('@type' => 'Organization', 'name' => $profile['works_for']),
            'description' => $profile['description'],
            'address' => $profile['address'],
            'telephone' => $profile['telephone'],
            'knowsAbout' => $this->one_or_list(KSSCTB_Fields::split_list($profile['knows_about'])),
            'alumniOf' => $this->one_or_list(array_map(array($this, 'to_school'), KSSCTB_Fields::split_lines($profile['alumni_of']))),
            'sameAs' => $this->get_urls($profile['same_as'])
        ));
    }

    private function to_school($name) {
        return array('@type' => 'EducationalOrganization', 'name' => $name);
    }

    private function get_person_image($user_id, $image, $real_photo_only) {
        if (KSSCTB_Fields::is_image_url($image)) {
            return $image;
        }
        if ($this->settings->get_general('person_image_fallback') !== 'avatar' || !get_option('show_avatars')) {
            return '';
        }
        $avatar = (string) get_avatar_url($user_id, array('size' => 200));
        if ($real_photo_only && preg_match('/(^|\.)gravatar\.com$/i', (string) wp_parse_url($avatar, PHP_URL_HOST))) {
            return '';
        }
        return KSSCTB_Fields::is_image_url($avatar) ? $avatar : '';
    }

    /**
     * 組織・会社
     */
    private function build_entity($kind, $values) {
        if ($values['name'] === '') {
            return null;
        }
        $logo = $this->to_image_object(KSSCTB_Fields::is_image_url($values['logo']) ? $values['logo'] : '');
        $address = $this->remove_empty(array(
            'streetAddress' => $values['street_address'],
            'addressLocality' => $values['address_locality'],
            'addressRegion' => $values['address_region'],
            'postalCode' => $values['postal_code'],
            'addressCountry' => $values['address_country']
        ));
        $employees = KSSCTB_Fields::parse_quantity($values['number_of_employees']);

        return $this->remove_empty(array(
            '@type' => $kind,
            'name' => $values['name'],
            'url' => KSSCTB_Fields::is_web_url($values['url']) ? $values['url'] : '',
            'logo' => $logo,
            'image' => $logo,
            'address' => $address ? array('@type' => 'PostalAddress') + $address : null,
            'telephone' => $values['telephone'],
            'description' => $values['description'],
            'legalName' => $values['legal_name'],
            'employee' => $values['representative_name'] === '' ? null : $this->remove_empty(array(
                '@type' => 'Person',
                'name' => $values['representative_name'],
                'jobTitle' => $values['representative_title']
            )),
            'foundingDate' => KSSCTB_Fields::normalize_date($values['founding_date']),
            'numberOfEmployees' => $employees ? array('@type' => 'QuantitativeValue') + $employees : null,
            'taxID' => $values['corporate_number'],
            'sameAs' => $this->get_urls($values['same_as'])
        ));
    }

    private function to_image_object($url) {
        return $url === '' ? null : array('@type' => 'ImageObject', 'url' => $url);
    }

    private function get_urls($value) {
        return $this->one_or_list(array_values(array_filter(KSSCTB_Fields::split_urls($value), array('KSSCTB_Fields', 'is_web_url'))));
    }

    /* ------------------------------------------------------------------
     * 一覧ページ
     * ---------------------------------------------------------------- */

    private function build_collection_page($archive_type) {
        $trail = $this->get_archive_trail($archive_type);
        $base = end($trail)['url'];
        $url = $this->get_paged_url($base);
        $breadcrumb = $this->build_breadcrumb($url, $trail);

        return $this->join($this->remove_empty(array(
            '@context' => 'https://schema.org',
            '@type' => 'CollectionPage',
            'url' => $url,
            'name' => $this->get_archive_title($archive_type),
            'description' => $this->get_archive_description($archive_type),
            'isPartOf' => $this->get_website(),
            'publisher' => $this->build_role('publisher', 'webpage'),
            'breadcrumb' => $breadcrumb ? array('@id' => $breadcrumb['@id']) : null,
            'mainEntity' => $this->get_item_list(),
            'inLanguage' => get_bloginfo('language')
        )), $breadcrumb);
    }

    /**
     * 投稿者の一覧ページを、その人の紹介ページとして出す
     */
    private function build_profile_page($user) {
        $trail = $this->get_archive_trail('author');
        $base = end($trail)['url'];
        $url = $this->get_paged_url($base);
        $breadcrumb = $this->build_breadcrumb($url, $trail);
        $person = $this->build_person($user->ID, array(), true);
        if (!$person) {
            return $this->build_collection_page('author');
        }
        $person_id = $base . '#person';

        $config = $this->settings->get_config();
        $types = KSSCTB_Fields::types();
        $articles = array();
        foreach ($this->get_listed_posts() as $post) {
            $type = isset($config['post_types'][$post->post_type]) ? $config['post_types'][$post->post_type] : 'article';
            $dates = $this->get_dates($post);
            $articles[] = $this->remove_empty(array(
                '@type' => $types[$type],
                ($type === 'webpage' ? 'name' : 'headline') => $this->to_text(get_the_title($post)),
                'url' => get_permalink($post),
                'datePublished' => $dates['published'],
                'author' => array('@id' => $person_id)
            ));
        }

        return $this->join($this->remove_empty(array(
            '@context' => 'https://schema.org',
            '@type' => 'ProfilePage',
            'url' => $url,
            'name' => $person['name'],
            'isPartOf' => $this->get_website(),
            'publisher' => $this->build_role('publisher', 'webpage'),
            'breadcrumb' => $breadcrumb ? array('@id' => $breadcrumb['@id']) : null,
            'mainEntity' => array('@type' => 'Person', '@id' => $person_id) + $person,
            'hasPart' => $articles,
            'inLanguage' => get_bloginfo('language')
        )), $breadcrumb);
    }

    private function get_website() {
        return array(
            '@type' => 'WebSite',
            'url' => home_url('/'),
            'name' => $this->to_text(get_bloginfo('name'))
        );
    }

    /**
     * ページに並んでいる記事のうち、公開しているもの
     *
     * ログインしている人には、非公開の記事も並ぶことがある。テーマなどが、公開していない記事を並べることもある。
     */
    private function get_listed_posts() {
        $posts = $GLOBALS['wp_query']->posts;
        return is_array($posts) ? array_values(array_filter($posts, array($this, 'is_public_post'))) : array();
    }

    private function is_public_post($post) {
        return $post instanceof WP_Post && $this->is_public_status(get_post_status($post));
    }

    private function get_item_list() {
        global $wp_query;
        $posts = $this->get_listed_posts();
        if (empty($posts)) {
            return null;
        }
        // トップページ専用のテンプレートは、最新の投稿を並べずに、別の内容を見せていることが多い
        if (is_home() && is_front_page() && basename($this->template) === 'front-page.php') {
            $this->notes[] = 'このテーマは、トップページ専用のテンプレート（front-page.php）を使っています。最新の投稿が並んでいるとは限らないので、記事の一覧は出力していません。';
            return null;
        }

        $items = array();
        foreach ($posts as $index => $post) {
            $items[] = $this->remove_empty(array(
                '@type' => 'ListItem',
                'position' => $index + 1,
                'url' => get_permalink($post),
                'name' => $this->to_text(get_the_title($post))
            ));
        }

        // 件数は、一覧の全体の数を書く決まり。全体が 1 ページに収まるときだけ書く。
        // ページに分けない一覧（nopaging）では、WordPress はページの数を数えず、0 のままにする
        $pages = (int) $wp_query->max_num_pages;
        $is_whole = $pages === 1 || ($pages === 0 && $wp_query->get('nopaging'));
        return $this->remove_empty(array(
            '@type' => 'ItemList',
            'numberOfItems' => $is_whole ? count($items) : null,
            'itemListElement' => $items
        ));
    }

    private function get_page_number() {
        return max(1, (int) get_query_var('paged'));
    }

    /**
     * 2 ページ目からは、そのページの URL にする
     */
    private function get_paged_url($base) {
        return $this->get_page_number() < 2 ? $base : $this->get_requested_url();
    }

    private function get_archive_title($archive_type) {
        if ($archive_type !== $this->get_core_archive_type()) {
            // ほかのプラグインが作る一覧ページ
            $labels = apply_filters('kssctb_archive_types', array());
            if (!empty($labels[$archive_type])) {
                return $this->to_text($labels[$archive_type]);
            }
        }
        if (get_queried_object() instanceof WP_Term && (is_category() || is_tag() || is_tax())) {
            return $this->to_text(single_term_title('', false));
        }
        if (is_author()) {
            return $this->to_text(get_the_author_meta('display_name', (int) get_query_var('author')));
        }
        if (is_date()) {
            $trail = $this->get_date_trail();
            return $trail ? end($trail)['name'] : '';
        }
        if ($archive_type === 'home') {
            $page_id = $this->get_posts_page_id();
            return $this->to_text($page_id ? get_the_title($page_id) : get_bloginfo('name'));
        }
        if (is_post_type_archive()) {
            $title = $this->to_text(post_type_archive_title('', false));
            if ($title !== '') {
                return $title;
            }
        }

        add_filter('get_the_archive_title_prefix', '__return_empty_string', 99);
        $title = $this->to_text(get_the_archive_title());
        remove_filter('get_the_archive_title_prefix', '__return_empty_string', 99);
        return $title;
    }

    private function get_archive_description($archive_type) {
        if ($this->get_page_number() > 1) {
            return '';
        }
        $object = get_queried_object();
        if ($object instanceof WP_Term) {
            $text = $object->description;
        } elseif ($object instanceof WP_User) {
            $text = $object->description;
        } elseif ($object instanceof WP_Post_Type && $archive_type === 'post_type_archive_' . $object->name) {
            $text = $object->description;
        } elseif ($archive_type === 'home' && !$this->get_posts_page_id()) {
            $text = get_bloginfo('description');
        } else {
            $text = '';
        }
        return $this->to_text(strip_shortcodes((string) $text));
    }

    /* ------------------------------------------------------------------
     * パンくずリスト
     * ---------------------------------------------------------------- */

    /**
     * @param array $trail トップページより下の道すじ（name・url）
     */
    private function build_breadcrumb($page_url, $trail) {
        if (!$this->settings->get_general('enable_breadcrumb')) {
            return null;
        }
        $home = home_url('/');
        $items = array();
        foreach (array_merge(array($this->text_crumb($this->settings->get_general('breadcrumb_home_name'), $home)), $trail) as $crumb) {
            $is_home_again = $items && untrailingslashit($crumb['url']) === untrailingslashit($home);
            if ($crumb['name'] === '' || !$crumb['url'] || $is_home_again) {
                continue;
            }
            $items[] = array(
                '@type' => 'ListItem',
                'position' => count($items) + 1,
                'name' => $crumb['name'],
                'item' => $crumb['url']
            );
        }
        // 1 つだけのパンくずリストは、Google では使われない
        return count($items) < 2 ? null : array(
            '@type' => 'BreadcrumbList',
            '@id' => $page_url . '#breadcrumb',
            'itemListElement' => $items
        );
    }

    private function crumb($html, $url) {
        return $this->text_crumb($this->to_text($html), $url);
    }

    private function text_crumb($name, $url) {
        return array('name' => $name, 'url' => is_string($url) ? $url : '');
    }

    private function get_post_trail($post, $url) {
        $trail = array();
        if ($post->post_type === 'post') {
            $trail = $this->get_page_trail($this->get_posts_page_id());
            $trail = array_merge($trail, $this->get_term_trail($this->get_main_category($post)));
        } elseif ($post->post_type !== 'page') {
            $trail = $this->get_post_type_archive_trail($post->post_type);
        }
        foreach (array_reverse(get_post_ancestors($post)) as $ancestor_id) {
            $trail = array_merge($trail, $this->get_page_trail($ancestor_id));
        }
        $trail[] = $this->crumb(get_the_title($post), $url);
        return $trail;
    }

    /**
     * 上の階層のページ。公開していないページは、題名と URL を出さない
     */
    private function get_page_trail($page_id) {
        return $page_id && $this->is_public_status(get_post_status($page_id))
            ? array($this->crumb(get_the_title($page_id), get_permalink($page_id)))
            : array();
    }

    /**
     * 「投稿ページ」にしている固定ページ。無いサイトは 0
     */
    private function get_posts_page_id() {
        return get_option('show_on_front') === 'page' ? (int) get_option('page_for_posts') : 0;
    }

    private function get_post_type_archive_trail($post_type) {
        $object = get_post_type_object($post_type);
        $url = $object && $object->has_archive ? get_post_type_archive_link($post_type) : '';
        return $url ? array($this->crumb(apply_filters('post_type_archive_title', $object->labels->name, $post_type), $url)) : array();
    }

    /**
     * URL に使われるカテゴリーと同じものを選ぶ。その下のカテゴリーにも入っていれば、そちらにする
     */
    private function get_main_category($post) {
        $categories = get_the_category($post->ID);
        if (empty($categories)) {
            return null;
        }
        $categories = wp_list_sort($categories, array('term_id' => 'ASC'));
        $main = get_term(apply_filters('post_link_category', $categories[0], $categories, $post), 'category');
        if (!$main instanceof WP_Term) {
            $main = $categories[0];
        }
        for ($i = 0; $i < count($categories); $i++) {
            foreach ($categories as $category) {
                if ((int) $category->parent === (int) $main->term_id) {
                    $main = $category;
                    break;
                }
            }
        }
        return $main;
    }

    /**
     * 親をたどって、上から順に並べる
     */
    private function get_term_trail($term) {
        if (!$term instanceof WP_Term) {
            return array();
        }
        $ids = array($term->term_id);
        if ($this->settings->get_general('breadcrumb_category_hierarchy')) {
            $ids = array_merge(array_reverse(get_ancestors($term->term_id, $term->taxonomy, 'taxonomy')), $ids);
        }
        $trail = array();
        foreach ($ids as $id) {
            $item = get_term($id, $term->taxonomy);
            if ($item instanceof WP_Term) {
                $trail[] = $this->crumb($item->name, get_term_link($item));
            }
        }
        return $trail;
    }

    /**
     * 一覧ページの道すじ。最後の項目が、その一覧の 1 ページ目
     */
    private function get_archive_trail($archive_type) {
        $url = $this->get_requested_url(true);
        $post_type = $this->get_requested_post_type();
        if ($archive_type === $this->get_core_archive_type()) {
            $trail = $this->get_core_archive_trail($archive_type);
            if (!$post_type || strpos($archive_type, 'post_type_archive_') === 0 || end($trail)['url'] === $url) {
                return $trail;
            }
        }
        // ほかのプラグインの一覧や、投稿タイプで絞った日付の一覧などは、いま開いている URL を使う
        $parents = is_string($post_type) ? $this->get_post_type_archive_trail($post_type) : array();
        $last = $this->text_crumb($this->get_archive_title($archive_type), $url);
        return $parents && $parents[0]['url'] !== $url ? array($parents[0], $last) : array($last);
    }

    private function get_core_archive_trail($archive_type) {
        $object = get_queried_object();
        if ($object instanceof WP_Term && (is_category() || is_tag() || is_tax())) {
            $parents = $object->taxonomy === 'category' || $object->taxonomy === 'post_tag'
                ? $this->get_page_trail($this->get_posts_page_id())
                : $this->get_taxonomy_archive_trail($object->taxonomy);
            return array_merge($parents, $this->get_term_trail($object));
        }
        if (is_author() && $object instanceof WP_User) {
            return array($this->text_crumb($this->get_archive_title($archive_type), get_author_posts_url($object->ID)));
        }
        if (is_date()) {
            return array_merge($this->get_page_trail($this->get_posts_page_id()), $this->get_date_trail());
        }
        if ($archive_type === 'home') {
            $page_id = $this->get_posts_page_id();
            return array($this->text_crumb($this->get_archive_title($archive_type), $page_id ? get_permalink($page_id) : home_url('/')));
        }
        if (is_post_type_archive()) {
            $trail = $this->get_post_type_archive_trail($this->get_archive_post_type());
            if ($trail) {
                return $trail;
            }
        }
        return array($this->text_crumb($this->get_archive_title($archive_type), $this->get_requested_url(true)));
    }

    private function get_taxonomy_archive_trail($taxonomy) {
        $object = get_taxonomy($taxonomy);
        $post_types = $object ? array_diff((array) $object->object_type, array('post', 'page')) : array();
        return count($post_types) === 1 ? $this->get_post_type_archive_trail(reset($post_types)) : array();
    }

    private function get_date_trail() {
        $year = (int) get_query_var('year');
        $month = (int) get_query_var('monthnum');
        $day = (int) get_query_var('day');
        $m = preg_replace('/\D/', '', (string) get_query_var('m'));
        if (!$year && strlen($m) >= 4) {
            $year = (int) substr($m, 0, 4);
            $month = strlen($m) >= 6 ? (int) substr($m, 4, 2) : 0;
            $day = strlen($m) >= 8 ? (int) substr($m, 6, 2) : 0;
        }
        if (!$year) {
            return array($this->crumb(get_the_archive_title(), $this->get_requested_url(true)));
        }

        $trail = array($this->crumb($this->format_date(_x('Y', 'yearly archives date format'), $year, 1, 1), get_year_link($year)));
        if ($month) {
            $trail[] = $this->crumb($this->format_date(_x('F Y', 'monthly archives date format'), $year, $month, 1), get_month_link($year, $month));
        }
        if ($month && $day) {
            $trail[] = $this->crumb($this->format_date(_x('F j, Y', 'daily archives date format'), $year, $month, $day), get_day_link($year, $month, $day));
        }
        return $trail;
    }

    private function format_date($format, $year, $month, $day) {
        return mysql2date($format, sprintf('%04d-%02d-%02d 00:00:00', $year, $month, $day));
    }

    /**
     * URL で絞っている投稿タイプ（/2026/?post_type=news など。投稿だけのときは空）
     */
    private function get_requested_post_type() {
        global $wp;
        $post_type = isset($wp->query_vars['post_type']) ? $wp->query_vars['post_type'] : '';
        return $post_type === 'post' ? '' : $post_type;
    }

    /**
     * ほかのプラグインの一覧を開いているとき、URL の ? の後ろにある、そのサイトで足した変数
     *
     * 一覧を切り替える変数（/news/?my_event_calendar=1 など）は、WordPress に登録されている。
     */
    private function get_custom_list_vars() {
        if ($this->get_current_archive_type() === $this->get_core_archive_type()) {
            return array();
        }
        $core = get_class_vars('WP');
        return array_diff_key($this->get_url_vars(), array_flip($core['public_query_vars']));
    }

    /**
     * 開いた URL の ? の後ろにある変数のうち、WordPress に登録されているもの（並びになっている変数も）
     *
     * 順番は WordPress が読む順、値は URL に書いてあるもの（ほかのプログラムが、読んだあとの値を変えたり消したりすることがある）。
     * WordPress が URL からは受け付けない、公開していない投稿タイプと分類は入れない。
     */
    private function get_url_vars() {
        global $wp;
        // phpcs:disable WordPress.Security.NonceVerification.Recommended -- 開いた URL を書くだけ
        $vars = array_intersect_key(array_flip($wp->public_query_vars), $_GET);
        $vars = wp_unslash(array_replace($vars, array_intersect_key($_GET, $vars)));
        // phpcs:enable
        if (isset($vars['post_type'])) {
            $public = get_post_types(array('publicly_queryable' => true));
            $vars['post_type'] = is_array($vars['post_type']) ? array_intersect($vars['post_type'], $public) : $vars['post_type'];
            if (!is_array($vars['post_type']) && !in_array($vars['post_type'], $public, true)) {
                unset($vars['post_type']);
            }
        }
        $taxonomy = isset($vars['taxonomy']) && is_string($vars['taxonomy']) ? get_taxonomy($vars['taxonomy']) : null;
        if ($taxonomy && !$taxonomy->publicly_queryable) {
            unset($vars['taxonomy'], $vars['term']);
        }
        return $vars;
    }

    /**
     * いま開いているページの URL（utm_source などは付けない）
     *
     * @param bool $is_first_page 2 ページ目以降でも、1 ページ目の URL にする
     */
    private function get_requested_url($is_first_page = false) {
        global $wp, $wp_rewrite;
        if (!empty($wp->request)) {
            // URL に index.php が入る設定のサイトでは、$wp->request に index.php が入らない
            $path = ($wp_rewrite->using_index_permalinks() ? '/' . $wp_rewrite->index : '') . '/' . $wp->request;
            if ($is_first_page) {
                $path = $this->replace('#/' . preg_quote($wp_rewrite->pagination_base, '#') . '/\d+$#', '', $path);
            }
            $url = home_url(user_trailingslashit($path));
            wp_parse_str((string) $wp->matched_query, $matched);
            $kept = $this->get_custom_list_vars();
            $post_type = $this->get_requested_post_type();
            if ($post_type && !isset($matched['post_type'])) {
                $kept['post_type'] = $post_type;
            }
        } else {
            // トップページと、パーマリンクが「基本」のサイト。カテゴリーやページの番号も、? の後ろにある
            $url = home_url('/');
            $kept = array_filter($this->get_url_vars(), function ($value) {
                return $value !== '';
            });
            if ($is_first_page) {
                unset($kept['paged']);
            }
        }
        // サイトの URL にもともと付いている変数（言語など）は、値が違うときだけ、開いた URL の値にする
        wp_parse_str((string) wp_parse_url($url, PHP_URL_QUERY), $own);
        if (array_intersect_key(array_replace($own, $kept), $own) !== $own) {
            return strtok($url, '?') . '?' . $this->to_query(array_replace($own, $kept));
        }
        $kept = array_diff_key($kept, $own);
        return $kept ? $url . (strpos($url, '?') === false ? '?' : '&') . $this->to_query($kept) : $url;
    }

    private function to_query($vars) {
        return http_build_query($vars, '', '&', PHP_QUERY_RFC3986);
    }

    /* ------------------------------------------------------------------
     * 配列の整理
     * ---------------------------------------------------------------- */

    /**
     * ページの構造化データとパンくずリストを 1 つにまとめる
     */
    private function join($schema, $breadcrumb) {
        if (!$breadcrumb) {
            return $schema;
        }
        $context = $schema['@context'];
        unset($schema['@context']);
        return array('@context' => $context, '@graph' => array($schema, $breadcrumb));
    }

    private function one_or_list($items) {
        $items = array_values($items);
        return count($items) === 1 ? $items[0] : $items;
    }

    private function remove_empty($values) {
        foreach ($values as $key => $value) {
            if ($value === null || $value === '' || $value === array() || $value === 0) {
                unset($values[$key]);
            }
        }
        return $values;
    }
}
