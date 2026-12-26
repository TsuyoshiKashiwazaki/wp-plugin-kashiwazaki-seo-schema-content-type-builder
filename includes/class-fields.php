<?php
/**
 * 入力項目の定義と、入力された値の整え方
 *
 * 著者・発行者・スポンサーの項目は、設定画面・保存・出力のすべてがこの定義を使う。
 */
if (!defined('ABSPATH')) {
    exit;
}

class KSSCTB_Fields {

    /**
     * 出力するタイプ（設定での名前 => schema.org の型名）
     */
    public static function types() {
        return array(
            'article' => 'Article',
            'newsarticle' => 'NewsArticle',
            'blogposting' => 'BlogPosting',
            'webpage' => 'WebPage'
        );
    }

    public static function type_description($type) {
        $descriptions = array(
            'article' => 'コラム・解説などの記事',
            'newsarticle' => 'ニュース・お知らせ',
            'blogposting' => 'ブログの記事',
            'webpage' => '記事ではないページ'
        );
        return $descriptions[$type];
    }

    /**
     * 著者・発行者・スポンサー
     */
    public static function roles() {
        return array(
            'author' => array(
                'label' => '著者',
                'property' => 'author',
                'description' => '記事やページを書いた人・組織です。',
                'type_key' => 'default_author_type'
            ),
            'publisher' => array(
                'label' => '発行者',
                'property' => 'publisher',
                'description' => 'このサイトを運営している組織・会社・人です。',
                'type_key' => 'publisher_type'
            ),
            'sponsor' => array(
                'label' => 'スポンサー',
                'property' => 'sponsor',
                'description' => '費用を出して支えている組織・会社・人です。いないときは「出力しない」のままにします。',
                'type_key' => 'sponsor_type'
            )
        );
    }

    public static function role_kinds() {
        return array(
            'none' => '出力しない',
            'Person' => '個人（Person）',
            'Organization' => '組織（Organization）',
            'Corporation' => '会社（Corporation）'
        );
    }

    /**
     * 組織・会社の項目
     *
     * 設定での名前は {役割}_{organization|corporation}_{ここの名前}。
     * 会社だけ名前が違うものは corporation_key に書く。
     */
    public static function entity_fields() {
        return array(
            'name' => array(
                'label' => '名前',
                'property' => 'name',
                'format' => 'text',
                'group' => 'basic',
                'required' => true,
                'placeholder' => '例: 〇〇メディア編集部',
                'help' => '読者に見せている名前です。空のままだと、この情報は出力されません。'
            ),
            'url' => array(
                'label' => 'サイトの URL',
                'property' => 'url',
                'format' => 'url',
                'group' => 'basic',
                'placeholder' => 'https://example.com/',
                'help' => 'この組織・会社の公式サイトの URL です。'
            ),
            'logo' => array(
                'label' => 'ロゴ画像',
                'property' => 'logo',
                'format' => 'image',
                'group' => 'basic',
                'placeholder' => 'https://example.com/logo.png',
                'help' => '112×112 ピクセル以上の画像を選びます。白い背景に置いても見える画像にしてください。'
            ),
            'description' => array(
                'label' => '説明',
                'property' => 'description',
                'format' => 'textarea',
                'group' => 'detail',
                'help' => 'どんな組織・会社かを 1〜2 文で書きます。'
            ),
            'legal_name' => array(
                'label' => '正式名称',
                'property' => 'legalName',
                'format' => 'text',
                'group' => 'detail',
                'placeholder' => '例: 株式会社〇〇',
                'help' => '登記している名前です。「名前」と違うときだけ入れます。'
            ),
            'same_as' => array(
                'label' => 'SNS・公式ページの URL',
                'property' => 'sameAs',
                'format' => 'urls',
                'group' => 'detail',
                'corporation_key' => 'social_media',
                'placeholder' => 'https://x.com/example',
                'help' => '同じ組織・会社だと分かるページの URL です。1 行に 1 つずつ、いくつでも入れられます。'
            ),
            'telephone' => array(
                'label' => '電話番号',
                'property' => 'telephone',
                'format' => 'text',
                'group' => 'detail',
                'placeholder' => '例: +81-3-1234-5678',
                'help' => '国番号（日本は +81）から書きます。ページの HTML に出るので、公開してよい番号だけを入れてください。'
            ),
            'postal_code' => array(
                'label' => '郵便番号',
                'property' => 'postalCode',
                'format' => 'text',
                'group' => 'detail',
                'placeholder' => '例: 100-0001',
                'help' => '所在地の郵便番号です。'
            ),
            'address_country' => array(
                'label' => '国',
                'property' => 'addressCountry',
                'format' => 'country',
                'group' => 'detail',
                'placeholder' => '例: JP',
                'help' => '2 文字の国コードで入れます。日本は JP です。'
            ),
            'address_region' => array(
                'label' => '都道府県',
                'property' => 'addressRegion',
                'format' => 'text',
                'group' => 'detail',
                'placeholder' => '例: 東京都',
                'help' => '所在地の都道府県です。'
            ),
            'address_locality' => array(
                'label' => '市区町村',
                'property' => 'addressLocality',
                'format' => 'text',
                'group' => 'detail',
                'placeholder' => '例: 千代田区',
                'help' => '所在地の市区町村です。'
            ),
            'street_address' => array(
                'label' => '町名・番地・建物名',
                'property' => 'streetAddress',
                'format' => 'text',
                'group' => 'detail',
                'placeholder' => '例: 千代田 1-1 〇〇ビル 3F',
                'help' => '市区町村より後ろの住所です。'
            ),
            'founding_date' => array(
                'label' => '設立日',
                'property' => 'foundingDate',
                'format' => 'date',
                'group' => 'detail',
                'placeholder' => '例: 2020-04-01',
                'help' => '年だけ（2020）や、年と月だけ（2020-04）でも入れられます。'
            ),
            'number_of_employees' => array(
                'label' => '従業員数',
                'property' => 'numberOfEmployees',
                'format' => 'quantity',
                'group' => 'detail',
                'placeholder' => '例: 50',
                'help' => '人数を数字で入れます。幅があるときは 10-50 のように書きます。'
            ),
            'representative_name' => array(
                'label' => '代表者の名前',
                'property' => 'employee',
                'format' => 'text',
                'group' => 'detail',
                'placeholder' => '例: 山田 太郎',
                'help' => '代表者を、この組織・会社で働く人として出力します。'
            ),
            'representative_title' => array(
                'label' => '代表者の役職',
                'property' => 'jobTitle',
                'format' => 'text',
                'group' => 'detail',
                'placeholder' => '例: 代表取締役',
                'help' => '「代表者の名前」を入れたときだけ出力します。'
            ),
            'corporate_number' => array(
                'label' => '法人番号',
                'property' => 'taxID',
                'format' => 'corporate_number',
                'group' => 'detail',
                'placeholder' => '例: 1234567890123',
                'help' => '日本の法人は、国税庁が公表している 13 桁の番号です。'
            )
        );
    }

    /**
     * 人物の項目（ユーザーごとに保存する）
     *
     * role_key があるものは、著者・発行者・スポンサーの設定の側にも同じ項目がある。
     */
    public static function person_fields() {
        // private: 公開する範囲が黙って広がらないように、発行者・スポンサーには、選んだときだけ使う項目
        return array(
            'profile_image' => array(
                'label' => '写真',
                'property' => 'image',
                'format' => 'image',
                'role_key' => 'image',
                'placeholder' => 'https://example.com/photo.jpg',
                'help' => '本人だと分かる写真や似顔絵を選びます。'
            ),
            'profile_url' => array(
                'label' => 'プロフィールページの URL',
                'property' => 'url',
                'format' => 'url',
                'role_key' => 'url',
                'placeholder' => '投稿者の一覧ページを使う',
                'help' => 'この人を紹介しているページの URL です。空のときは、投稿者の一覧ページの URL を使います。'
            ),
            'job_title' => array(
                'label' => '肩書・職業',
                'property' => 'jobTitle',
                'format' => 'text',
                'role_key' => 'job_title',
                'placeholder' => '例: 編集者',
                'help' => '名前と一緒に見せている肩書や職業です。'
            ),
            'works_for' => array(
                'label' => '所属',
                'property' => 'worksFor',
                'format' => 'text',
                'role_key' => 'works_for',
                'placeholder' => '例: 株式会社〇〇',
                'help' => '勤め先や所属している団体の名前です。'
            ),
            'description' => array(
                'label' => '紹介文',
                'property' => 'description',
                'format' => 'textarea',
                'role_key' => 'description',
                'help' => '経歴や専門を 1〜3 文で書きます。'
            ),
            'knows_about' => array(
                'label' => '専門分野',
                'property' => 'knowsAbout',
                'format' => 'text',
                'role_key' => 'knows_about',
                'placeholder' => '例: SEO, Webマーケティング',
                'help' => 'いくつかあるときは、カンマ（,）か読点（、）で区切ります。'
            ),
            'same_as' => array(
                'label' => 'SNS・ほかのプロフィールの URL',
                'property' => 'sameAs',
                'format' => 'urls',
                'placeholder' => 'https://x.com/example',
                'help' => '同じ人だと分かるページの URL です。1 行に 1 つずつ、いくつでも入れられます。'
            ),
            'alumni_of' => array(
                'label' => '出身校',
                'property' => 'alumniOf',
                'format' => 'textarea',
                'role_key' => 'alumni_of',
                'help' => 'いくつかあるときは、1 行に 1 校ずつ書きます。'
            ),
            'address' => array(
                'label' => '住所',
                'property' => 'address',
                'format' => 'text',
                'role_key' => 'address',
                'private' => true,
                'placeholder' => '例: 東京都千代田区',
                'help' => 'ページの HTML に出ます。公開してよい範囲（都道府県や市区町村まで）だけを入れてください。発行者・スポンサーにも出すかは、「著者・発行者」のタブで選びます。'
            ),
            'telephone' => array(
                'label' => '電話番号',
                'property' => 'telephone',
                'format' => 'text',
                'role_key' => 'telephone',
                'private' => true,
                'placeholder' => '例: +81-3-1234-5678',
                'help' => 'ページの HTML に出ます。公開してよい番号だけを入れてください。発行者・スポンサーにも出すかは、「著者・発行者」のタブで選びます。'
            )
        );
    }

    /**
     * 住所と電話番号
     */
    public static function private_person_keys() {
        return array_keys(array_filter(self::person_fields(), function ($field) {
            return !empty($field['private']);
        }));
    }

    /**
     * タイプごとの項目
     */
    public static function type_fields($type) {
        $fields = array(
            'article' => array(
                'article_section' => array(
                    'label' => '記事の分野',
                    'property' => 'articleSection',
                    'format' => 'text',
                    'default' => '',
                    'placeholder' => 'カテゴリーの名前を使う（自動）',
                    'help' => '記事の編集画面の「記事の分野」が空の記事にだけ、ここに入れた言葉が出ます。編集画面で入れた記事では、そちらが出ます。ここも空のときは、カテゴリーの名前を使います。いくつかあるときはカンマで区切ります。'
                ),
                'include_article_body' => array(
                    'label' => '記事の本文',
                    'property' => 'articleBody',
                    'format' => 'bool',
                    'default' => true,
                    'checkbox' => '本文も入れる（先頭の 5,000 文字まで）',
                    'help' => '会員だけなど、一部の人にだけ見せる記事があるサイトでは、オフにして、その記事に「抜粋」と「アイキャッチ画像」を付けてください（無いと、本文の先頭 160 文字と、本文の画像が使われます）。文章の長さ（wordCount）は、オフにしても本文から数えて出力します。パスワード付きの記事には、もともと何も出力しません。'
                )
            ),
            'blogposting' => array(
                'enable_comments' => array(
                    'label' => 'コメントの数',
                    'property' => 'commentCount',
                    'format' => 'bool',
                    'default' => false,
                    'checkbox' => '承認したコメントの数を入れる',
                    'help' => 'コメントが 0 件の記事には入りません。'
                )
            ),
            'webpage' => array(
                'enable_speakable' => array(
                    'label' => '音声での読み上げ',
                    'property' => 'speakable',
                    'format' => 'bool',
                    'default' => false,
                    'checkbox' => '読み上げに向いた場所を伝える',
                    'help' => 'Google では試験中の機能です。使われるのは、英語で公開しているサイトの内容を、米国で Google Home を英語で使っている人に読み上げるときだけです。日本語のサイトではオフのままでかまいません。'
                ),
                'speakable_selector' => array(
                    'label' => '読み上げる場所',
                    'property' => 'cssSelector',
                    'format' => 'text',
                    'default' => '',
                    'placeholder' => self::default_speakable_selector(),
                    'help' => 'CSS のセレクターを、カンマで区切って入れます。空のときは、ページの見出し（h1）と、本文（.entry-content）の最初の段落を伝えます。',
                    'depends' => 'enable_speakable'
                )
            )
        );

        return isset($fields[$type]) ? $fields[$type] : array();
    }

    public static function default_speakable_selector() {
        return 'h1, .entry-content > p:first-of-type';
    }

    /**
     * 全体の設定
     *
     * tab は設定画面のどのタブに出すか。
     */
    public static function general_fields() {
        return array(
            'author_archive_schema' => array(
                'tab' => 'pages',
                'label' => '投稿者の一覧ページで出力するタイプ',
                'format' => 'choice',
                'choices' => array('CollectionPage', 'ProfilePage'),
                'default' => 'CollectionPage'
            ),
            'person_image_fallback' => array(
                'tab' => 'persons',
                'label' => '写真を入れていない人',
                'property' => 'image',
                'format' => 'choice',
                'choices' => array('avatar', 'none'),
                'choice_labels' => array(
                    'avatar' => 'WordPress のアバター（Gravatar）を使う',
                    'none' => '写真を出力しない'
                ),
                'default' => 'avatar',
                'help' => 'アバターを登録していない人には、人の形をした初期の絵が使われます。それを出したくないときは「写真を出力しない」にします。'
            ),
            'enable_breadcrumb' => array(
                'tab' => 'breadcrumb',
                'label' => 'パンくずリスト',
                'property' => 'BreadcrumbList',
                'format' => 'bool',
                'default' => false,
                'checkbox' => 'パンくずリストを出力する',
                'help' => '「出力するページ」で選んだページに付きます。テーマやほかのプラグインがパンくずリストを出しているときは、重なるのでオフのままにします。'
            ),
            'breadcrumb_home_name' => array(
                'tab' => 'breadcrumb',
                'label' => '最初の項目の名前',
                'property' => 'name',
                'format' => 'text',
                'default' => 'ホーム',
                'placeholder' => 'ホーム',
                'help' => 'トップページを表す名前です。画面に見えているパンくずリストと同じ名前にします。',
                'depends' => 'enable_breadcrumb'
            ),
            'breadcrumb_category_hierarchy' => array(
                'tab' => 'breadcrumb',
                'label' => '親カテゴリー',
                'format' => 'bool',
                'default' => true,
                'checkbox' => '親カテゴリーも並べる',
                'help' => 'オフにすると、記事が入っているカテゴリー 1 つだけになります。',
                'depends' => 'enable_breadcrumb'
            ),
            'enable_debug_log' => array(
                'tab' => 'other',
                'label' => '動作の記録',
                'format' => 'bool',
                'default' => false,
                'checkbox' => 'どのページに何を出力したかを、サーバーのエラーログに書く',
                'help' => '出力されない原因を調べるときだけオンにします。ページが表示されるたびに 1 行ずつ書きます。'
            ),
            'delete_data_on_uninstall' => array(
                'tab' => 'other',
                'label' => 'プラグインを削除したとき',
                'format' => 'bool',
                'default' => false,
                'checkbox' => '設定・人物プロフィール・記事に入れた分野も消す',
                'help' => 'オフのままなら、プラグインを入れ直したときに、いまの設定がそのまま使えます。'
            )
        );
    }

    public static function general_defaults() {
        return wp_list_pluck(self::general_fields(), 'default');
    }

    /**
     * 組織・会社の項目の、設定での名前（例: publisher_organization_name）
     */
    public static function entity_key($role, $set, $field) {
        $fields = self::entity_fields();
        $suffix = $field;
        if ($set === 'corporation' && !empty($fields[$field]['corporation_key'])) {
            $suffix = $fields[$field]['corporation_key'];
        }
        return $role . '_' . $set . '_' . $suffix;
    }

    /**
     * 入力された値を、項目の形式に合わせて整える
     *
     * @param string $format 形式
     * @param mixed $value 入力された値（スラッシュを外したもの）
     * @param string $error 直してほしいことがあるときの文（なければ空）
     * @return mixed 整えた値
     */
    public static function sanitize($format, $value, &$error = '') {
        $error = '';

        if ($format === 'bool') {
            return $value === true || $value === 1 || $value === '1' || $value === 'true';
        }

        if (is_array($value) || is_object($value)) {
            return '';
        }

        switch ($format) {
            case 'url':
                return self::sanitize_url($value, $error);

            case 'image':
                $url = self::sanitize_url($value, $error);
                if ($url !== '' && !self::is_image_url($url)) {
                    $error = '画像の URL が正しくありません（ファイルの名前がありません）。';
                }
                return $url;

            case 'urls':
                $urls = array();
                foreach (self::split_urls($value) as $line) {
                    $line_error = '';
                    $url = self::sanitize_url($line, $line_error);
                    if ($line_error !== '') {
                        $error = $line_error;
                        $url = $line;
                    }
                    if ($url !== '') {
                        $urls[] = $url;
                    }
                }
                return implode("\n", array_values(array_unique($urls)));

            case 'textarea':
                return self::clean_text($value, true);

            case 'date':
                $text = self::clean_text($value);
                $date = self::normalize_date($text);
                if ($text !== '' && $date === '') {
                    $error = '日付は 2020-04-01 のように入れてください。';
                    return $text;
                }
                return $date;

            case 'quantity':
                $text = self::clean_text($value);
                if ($text !== '' && !self::parse_quantity($text)) {
                    $error = '人数は 50 または 10-50 のように、数字で入れてください。';
                }
                return $text;

            case 'country':
                $text = self::clean_text($value);
                if (in_array(strtolower($text), array('日本', 'japan', 'jpn'), true)) {
                    return 'JP';
                }
                return preg_match('/^[a-z]{2}$/i', $text) ? strtoupper($text) : $text;

            case 'corporate_number':
                $text = self::clean_text($value);
                $digits = preg_replace('/[\s\-]/', '', self::to_half_width($text));
                if (preg_match('/^T?(\d{13})$/i', $digits, $matches)) {
                    return $matches[1];
                }
                return $text;

            default:
                return self::clean_text($value);
        }
    }

    /**
     * タグ・制御文字・余分な空白を取り除く（% や引用符はそのまま残す）
     */
    public static function clean_text($value, $keep_newlines = false) {
        $value = wp_check_invalid_utf8((string) $value);
        $value = (string) preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', '', $value);
        do {
            // 取り除いたあとに、前後の文字がつながって新しいタグになることがある
            $before = $value;
            $value = (string) preg_replace('@<(script|style)\b[^>]*>.*?</\1>@si', '', $value);
            $value = (string) preg_replace('@</?[a-z!][^>]*>@i', '', $value);
        } while ($value !== $before);
        if ($keep_newlines) {
            $value = str_replace(array("\r\n", "\r"), "\n", $value);
            $value = (string) preg_replace('/[ \t]+/', ' ', $value);
        } else {
            $value = (string) preg_replace('/[ \t\r\n]+/', ' ', $value);
        }
        return trim($value);
    }

    private static function to_half_width($value) {
        // U+FF01〜U+FF5E は、半角の「!」〜「~」と同じ順に並んでいる（mbstring の無いサーバーでも動くように、番号で変える）
        $half = preg_replace_callback('/[\x{FF01}-\x{FF5E}]/u', function ($match) {
            return chr((ord($match[0][1]) - 0xBC) * 0x40 + ord($match[0][2]) - 0x60);
        }, str_replace("\u{3000}", ' ', $value));
        return $half === null ? $value : $half;
    }

    /**
     * URL を整える。「/about/」はこのサイトの URL に、「example.com」は https:// を付けた形にする
     */
    private static function sanitize_url($value, &$error = '') {
        $error = '';
        $value = trim(wp_check_invalid_utf8((string) $value));
        if ($value === '') {
            return '';
        }

        $candidate = $value;
        if (strpos($candidate, '//') === 0) {
            $candidate = (is_ssl() ? 'https:' : 'http:') . $candidate;
        } elseif ($candidate[0] === '/') {
            $candidate = self::site_origin() . $candidate;
        } elseif (!preg_match('#^[a-z][a-z0-9+.\-]*:#i', $candidate) && preg_match('#^[^\s/]+\.[^\s/]+#', $candidate)) {
            $candidate = 'https://' . $candidate;
        }

        // esc_url_raw() は、URL ではない文字にも http:// を付けて返すので、先に形を見る
        $url = preg_match('#^https?://#i', $candidate) ? esc_url_raw($candidate, array('http', 'https')) : '';
        if (!self::is_web_url($url)) {
            $error = 'URL は https:// から始まる形で入れてください。';
            return $value;
        }
        return $url;
    }

    /**
     * このサイトの https://example.com の部分
     */
    public static function site_origin() {
        $parts = wp_parse_url(home_url('/'));
        if (empty($parts['host'])) {
            return '';
        }
        $origin = (isset($parts['scheme']) ? $parts['scheme'] : 'https') . '://' . $parts['host'];
        return isset($parts['port']) ? $origin . ':' . $parts['port'] : $origin;
    }

    public static function is_web_url($url) {
        if (!is_string($url) || $url === '') {
            return false;
        }
        $parts = wp_parse_url($url);
        return is_array($parts) && !empty($parts['host']) && isset($parts['scheme'])
            && in_array(strtolower($parts['scheme']), array('http', 'https'), true);
    }

    /**
     * 画像の URL として使えるか
     *
     * 「…/2024/02/.png」や「…/-300x200.png」のように、ファイルの名前が欠けたものは使わない。
     */
    public static function is_image_url($url) {
        if (!self::is_web_url($url)) {
            return false;
        }
        $path = (string) wp_parse_url($url, PHP_URL_PATH);
        $name = $path === '' || substr($path, -1) === '/' ? '' : wp_basename($path);
        if ($name === '') {
            // アバターのように、ファイル名ではなく ? の後ろで画像を選ぶ URL もある
            return (string) wp_parse_url($url, PHP_URL_QUERY) !== '';
        }
        return !preg_match('/^(?:-(?:\d+x\d+|scaled|rotated|e?\d+))*\.[a-z0-9]+$/i', $name);
    }

    /**
     * 複数の URL を 1 つずつに分ける（改行・空白・カンマ区切り）
     */
    public static function split_urls($value) {
        $lines = preg_split('/[\s,、，]+(?=(?:https?:)?\/\/)|[\r\n]+/iu', (string) $value);
        $urls = array();
        foreach (is_array($lines) ? $lines : array() as $line) {
            $line = self::trim_separators($line);
            if ($line !== '') {
                $urls[] = $line;
            }
        }
        return $urls;
    }

    /**
     * カンマ区切りの文字を配列にする
     */
    public static function split_list($value) {
        $items = preg_split('/[,、，\r\n]+/u', (string) $value);
        $list = array();
        foreach (is_array($items) ? $items : array() as $item) {
            $item = self::trim_separators($item);
            if ($item !== '' && !in_array($item, $list, true)) {
                $list[] = $item;
            }
        }
        return $list;
    }

    /**
     * 1 行に 1 つずつ書いた文字を配列にする
     */
    public static function split_lines($value) {
        return array_values(array_unique(array_filter(array_map('trim', explode("\n", (string) $value)), 'strlen')));
    }

    /**
     * 前後の空白と、区切りの文字を取る（trim() に「、」を渡すと、日本語の文字が途中で切れることがある）
     */
    private static function trim_separators($text) {
        return (string) preg_replace('/^[\s,、，]+|[\s,、，]+$/u', '', $text);
    }

    /**
     * 日付を ISO 8601（2020-04-01・2020-04・2020）にそろえる。読み取れないときは空
     */
    public static function normalize_date($value) {
        $value = trim(self::to_half_width((string) $value));
        if (!preg_match('/^(\d{4})(?:\s*[年\/.\-]\s*(\d{1,2})(?:\s*[月\/.\-]\s*(\d{1,2}))?)?\s*[年月日]?$/u', $value, $m)) {
            return '';
        }
        if (!isset($m[2])) {
            return $m[1];
        }
        if (!checkdate((int) $m[2], isset($m[3]) ? (int) $m[3] : 1, (int) $m[1])) {
            return '';
        }
        return isset($m[3])
            ? sprintf('%s-%02d-%02d', $m[1], $m[2], $m[3])
            : sprintf('%s-%02d', $m[1], $m[2]);
    }

    /**
     * 人数を読み取る（「50」「1,000 人」「10-50」）。読み取れないときは null
     */
    public static function parse_quantity($value) {
        $value = str_replace(',', '', self::to_half_width((string) $value));
        // 「1万人」「5k」のように、桁を表す字が付いているものは読み取らない
        if (preg_match('/\d\s*(?:[十百千万億兆]|(?:[km]|bn|thousand|million|billion)(?![a-z]))/iu', $value)) {
            return null;
        }
        if (!preg_match('/^\D*(\d+)(?:\s*(?:人|名)?\s*[-~〜～–—]\s*(\d+))?\s*\D*$/u', $value, $m)) {
            return null;
        }
        if (isset($m[2])) {
            return array('minValue' => min((int) $m[1], (int) $m[2]), 'maxValue' => max((int) $m[1], (int) $m[2]));
        }
        return array('value' => (int) $m[1]);
    }
}
