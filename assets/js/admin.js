/**
 * Kashiwazaki SEO Schema Content Type Builder - 設定画面
 */
(function ($) {
    'use strict';

    const app = window.kssctbAdmin;
    const root = document.getElementById('kssctb-app');
    if (!app || !root) {
        return;
    }

    let state = app.state;
    let persons = app.persons;
    let changedPersons = new Set();
    let currentPerson = 0;
    let errors = {};
    let isDirty = false;
    let isBusy = false;
    let changeCount = 0;
    // 選び直す前の内容（元の選び方に戻したときに使う）
    let kept = {};

    const saveButton = document.getElementById('kssctb-save');
    const statusArea = document.getElementById('kssctb-status');

    /* ------------------------------------------------------------------
     * 部品
     * ---------------------------------------------------------------- */

    function h(tag, props, ...children) {
        const node = document.createElement(tag);
        Object.entries(props || {}).forEach(([key, value]) => {
            if (value === undefined || value === null || value === false) {
                return;
            }
            if (key.startsWith('on')) {
                node.addEventListener(key.slice(2), value);
            } else if (key === 'value' || key === 'checked' || key === 'disabled' || key === 'hidden' || key === 'open') {
                node[key] = value;
            } else {
                node.setAttribute(key, value === true ? '' : value);
            }
        });
        return add(node, children);
    }

    /**
     * 中身を足す（null などの「無い」ものは飛ばす）
     */
    function add(node, ...children) {
        node.append(...children.flat(6).filter((child) => child !== undefined && child !== null && child !== false));
        return node;
    }

    function toId(path) {
        return 'kssctb-' + path.replace(/[^A-Za-z0-9_-]+/g, '-');
    }

    function getIn(path) {
        const keys = path.split('.');
        let target = keys[0] === 'persons' ? { persons: persons } : state;
        keys.forEach((key) => {
            target = target === undefined || target === null ? undefined : target[key];
        });
        return target;
    }

    function setIn(path, value) {
        const keys = path.split('.');
        const last = keys.pop();
        let target = keys[0] === 'persons' ? { persons: persons } : state;
        keys.forEach((key) => {
            target = target[key];
        });
        target[last] = value;
        if (keys[0] === 'persons') {
            changedPersons.add(keys[1]);
        }
        markDirty();
    }

    function markDirty() {
        isDirty = true;
        changeCount++;
        showStatus('保存していない変更があります。', 'dirty');
    }

    function showStatus(message, type) {
        statusArea.textContent = message;
        statusArea.className = 'kssctb-status' + (type ? ' is-' + type : '');
    }

    /**
     * 項目の横に付ける (i)
     */
    function tip(text) {
        return text ? h('span', { class: 'kssctb-tip', tabindex: '0', role: 'note', 'aria-label': text, 'data-tip': text }, 'i') : null;
    }

    /**
     * 説明が画面の右にはみ出さないように、左へずらす
     */
    function placeTip(node) {
        const left = node.getBoundingClientRect().left;
        const width = Math.min(300, document.documentElement.clientWidth - 24);
        node.style.setProperty('--kssctb-shift', Math.min(-8, document.documentElement.clientWidth - 12 - width - left) + 'px');
    }

    function choice(value, label, selected) {
        const option = h('option', { value: value }, label);
        option.selected = String(value) === String(selected);
        return option;
    }

    function table(...rows) {
        return h('table', { class: 'form-table kssctb-form', role: 'presentation' }, h('tbody', {}, rows));
    }

    /**
     * 項目 1 つ分の行
     */
    function row(path, field, control) {
        const id = toId(path);
        const error = errors[path];
        const item = h('tr', { 'data-path': path, class: error ? 'has-error' : '' },
            h('th', { scope: 'row' },
                h('label', { for: id }, field.label),
                field.required ? h('span', { class: 'kssctb-required' }, '必須') : null,
                tip(field.help),
                field.property ? h('span', { class: 'kssctb-property' }, field.property) : null
            ),
            h('td', {}, control, h('p', { class: 'kssctb-error', role: 'alert', id: id + '-error', hidden: !error }, error || ''))
        );
        const target = error ? item.querySelector('#' + id) : null;
        if (target) {
            target.setAttribute('aria-invalid', 'true');
            target.setAttribute('aria-describedby', id + '-error');
        }
        return item;
    }

    function clearError(path) {
        if (!errors[path]) {
            return;
        }
        delete errors[path];
        const item = root.querySelector('[data-path="' + path + '"]');
        if (item) {
            item.classList.remove('has-error');
            item.querySelector('.kssctb-error').hidden = true;
            item.querySelectorAll('[aria-invalid]').forEach((node) => {
                node.removeAttribute('aria-invalid');
                node.removeAttribute('aria-describedby');
            });
        }
    }

    /**
     * 選び直した欄と、その下の欄の「直してほしい」の文を消す（描き直す前に呼ぶ）
     */
    function forgetErrors(path) {
        Object.keys(errors).forEach((key) => {
            if (key === path || key.startsWith(path + '.')) {
                delete errors[key];
            }
        });
    }

    function input(path, field, afterChange) {
        const id = toId(path);
        const value = getIn(path);
        const change = (next) => {
            clearError(path);
            setIn(path, next);
            if (afterChange) {
                afterChange();
            }
        };

        if (field.format === 'bool') {
            return h('label', { class: 'kssctb-check' },
                h('input', { type: 'checkbox', id: id, checked: !!value, onchange: (event) => change(event.target.checked) }),
                field.checkbox
            );
        }
        if (field.format === 'choice') {
            return h('select', { id: id, onchange: (event) => change(event.target.value) },
                Object.entries(field.choice_labels).map(([key, label]) => choice(key, label, value))
            );
        }
        const common = {
            id: id,
            placeholder: field.placeholder,
            value: value === undefined || value === null ? '' : value,
            oninput: (event) => change(event.target.value)
        };
        if (field.format === 'textarea' || field.format === 'urls') {
            return h('textarea', Object.assign({ rows: field.format === 'urls' ? 3 : 4 }, common));
        }
        if (field.format === 'image') {
            return imageInput(path, common, change);
        }
        return h('input', Object.assign({ type: 'text', inputmode: field.format === 'url' ? 'url' : null }, common));
    }

    function imageInput(path, common, change) {
        const preview = h('img', { class: 'kssctb-thumb', alt: '' });
        const problem = h('p', { class: 'kssctb-image-problem', role: 'status', hidden: true }, 'この URL の画像を表示できません。URL を確かめてください。');
        const removeButton = h('button', { type: 'button', class: 'button', onclick: () => update('') }, '外す');
        let timer = 0;
        const textInput = h('input', Object.assign({ type: 'text', inputmode: 'url' }, common, {
            oninput: (event) => {
                change(event.target.value);
                window.clearTimeout(timer);
                timer = window.setTimeout(refresh, 400);
            }
        }));
        const update = (url) => {
            textInput.value = url;
            change(url);
            refresh();
        };
        const refresh = () => {
            const url = textInput.value.trim();
            const isShort = /^[^\s\/:]+\.[^\s\/:]+\/./.test(url);
            removeButton.hidden = url === '';
            problem.hidden = true;
            // example.com/logo.png や /files/logo.png も、保存すると URL になる
            preview.hidden = !isShort && !/^(https?:\/\/|\/)/i.test(url);
            if (preview.hidden) {
                preview.removeAttribute('src');
            } else {
                preview.src = isShort ? 'https://' + url : url;
            }
        };
        preview.addEventListener('error', () => {
            preview.hidden = true;
            problem.hidden = false;
        });
        refresh();
        return h('div', { class: 'kssctb-image' },
            textInput,
            h('button', { type: 'button', class: 'button', onclick: () => chooseImage(update) }, '画像を選ぶ'),
            removeButton,
            preview,
            problem
        );
    }

    function chooseImage(done) {
        const frame = wp.media({
            title: '画像を選ぶ',
            library: { type: 'image' },
            button: { text: 'この画像を使う' },
            multiple: false
        });
        frame.on('select', () => done(frame.state().get('selection').first().toJSON().url));
        frame.open();
    }

    function generalRows(tab, afterChange) {
        return Object.entries(app.generalFields)
            .filter(([, field]) => field.tab === tab && field.format !== undefined && field.label)
            .filter(([, field]) => !field.depends || state.general[field.depends])
            .map(([key, field]) => row('general.' + key, field, input('general.' + key, field, () => afterChange(key))));
    }

    /* ------------------------------------------------------------------
     * 出力するページ
     * ---------------------------------------------------------------- */

    function renderPages(panel) {
        const postTypes = app.postTypes;
        const hasTargets = Object.values(state.postTypes).some(Boolean) || state.archives.length > 0;

        if (!hasTargets) {
            add(panel, h('div', { class: 'kssctb-box' },
                h('p', {}, 'まだ、どのページにも出力していません。下の表で選ぶか、おすすめの設定から始めてください。'),
                h('p', {},
                    h('button', { type: 'button', class: 'button', onclick: useRecommended }, 'おすすめの設定を入れる'),
                    tip('投稿は Article、固定ページは WebPage、一覧ページは CollectionPage にします。著者は記事の投稿者、発行者はこのサイトにします（もう選んであるときは、変えません）。「変更を保存」を押すまでは反映されません。')
                )
            ));
        }

        add(panel,
            h('h2', {}, '投稿・固定ページ'),
            bulkChange(
                postTypes.filter((item) => item.registered && !state.postTypes[item.name]),
                typeChoices(''),
                (item, value) => {
                    state.postTypes[item.name] = value;
                },
                'postTypes.'
            ),
            h('table', { class: 'widefat striped kssctb-table' },
                h('thead', {}, h('tr', {},
                    h('th', { scope: 'col' }, 'ページの種類'),
                    h('th', { scope: 'col', class: 'kssctb-count' }, '公開中'),
                    h('th', { scope: 'col', class: 'kssctb-select' }, '出力するタイプ', tip('1 種類のページに出力するのは 1 つだけです。迷ったら、記事は Article、記事でないページは WebPage にします。'))
                )),
                h('tbody', {}, postTypes.map((item) => pageRow(item, 'postTypes.' + item.name, item.count + ' 件',
                    h('select', {
                        id: toId('postTypes.' + item.name),
                        onchange: (event) => {
                            state.postTypes[item.name] = event.target.value;
                            markDirty();
                            render('pages', event.target.id);
                        }
                    }, typeChoices(state.postTypes[item.name] || '', true))
                )))
            ),
            h('h2', {}, '一覧ページ'),
            bulkChange(
                app.archives.filter((item) => item.registered && !state.archives.includes(item.name)),
                [choice('CollectionPage', 'CollectionPage（記事の一覧）', 'CollectionPage')],
                (item) => {
                    state.archives.push(item.name);
                },
                'archives.'
            ),
            h('table', { class: 'widefat striped kssctb-table' },
                h('thead', {}, h('tr', {},
                    h('th', { scope: 'col' }, 'ページの種類'),
                    h('th', { scope: 'col', class: 'kssctb-select' }, '出力するタイプ', tip('CollectionPage は、ページに並んでいる記事の一覧を伝えます。ProfilePage は、その投稿者がどんな人かを伝えます。'))
                )),
                h('tbody', {}, app.archives.map((item) => pageRow(item, 'archives.' + item.name, null, archiveSelect(item))))
            )
        );
    }

    function pageRow(item, path, count, control) {
        return h('tr', {},
            h('th', { scope: 'row' },
                h('label', { for: toId(path) }, item.label),
                item.label !== item.name ? h('code', {}, item.name) : null,
                item.registered ? null : h('span', { class: 'kssctb-muted' }, 'いまは使われていません（プラグインやテーマを止めているときは、このまま残せます）')
            ),
            count === null ? null : h('td', { class: 'kssctb-count' }, item.registered ? count : '－'),
            h('td', { class: 'kssctb-select' }, control)
        );
    }

    function typeChoices(selected, withNone) {
        const choices = Object.entries(app.types).map(([key, type]) => choice(key, type.name + '（' + type.description + '）', selected));
        return withNone ? [choice('', '出力しない', selected)].concat(choices) : choices;
    }

    function archiveSelect(item) {
        const isOn = state.archives.includes(item.name);
        const selected = isOn ? (item.name === 'author' ? state.general.author_archive_schema : 'CollectionPage') : '';
        return h('select', {
            id: toId('archives.' + item.name),
            onchange: (event) => {
                state.archives = state.archives.filter((name) => name !== item.name);
                if (event.target.value) {
                    state.archives.push(item.name);
                }
                if (item.name === 'author' && event.target.value) {
                    state.general.author_archive_schema = event.target.value;
                }
                markDirty();
                render('pages', event.target.id);
            }
        },
        choice('', '出力しない', selected),
        choice('CollectionPage', 'CollectionPage（記事の一覧）', selected),
        item.name === 'author' ? choice('ProfilePage', 'ProfilePage（その人の紹介ページ）', selected) : null);
    }

    /**
     * 「出力しない」が多いときだけ出す、まとめて変える欄
     */
    function bulkChange(items, choices, apply, path) {
        if (items.length < 4) {
            return null;
        }
        const select = h('select', { 'aria-label': 'まとめて変えるタイプ' }, choices);
        return h('div', { class: 'kssctb-bulk' },
            '「出力しない」の ' + items.length + ' 種類を、まとめて',
            select,
            h('button', {
                type: 'button',
                class: 'button',
                onclick: () => {
                    items.forEach((item) => apply(item, select.value));
                    markDirty();
                    // この欄は消えるので、変えた最初の行へ操作の位置を移す
                    render('pages', toId(path + items[0].name));
                }
            }, 'に変える')
        );
    }

    function useRecommended() {
        app.postTypes.forEach((item) => {
            if (item.name === 'post' || item.name === 'page') {
                state.postTypes[item.name] = item.name === 'post' ? 'article' : 'webpage';
            }
        });
        state.archives = app.archives.filter((item) => item.recommended).map((item) => item.name);
        state.general.author_archive_schema = 'CollectionPage';
        if (state.common.author.kind === 'none') {
            state.common.author.kind = 'Person';
            selectUser('author', 'common.author', state.common.author, 0);
        }
        if (state.common.publisher.kind === 'none') {
            state.common.publisher.kind = 'Organization';
            fillWithSite(state.common.publisher.organization);
        }
        markDirty();
        renderAll();
        showStatus('おすすめの設定を入れました。「変更を保存」を押すと反映されます。', 'dirty');
    }

    /* ------------------------------------------------------------------
     * 著者・発行者・スポンサー
     * ---------------------------------------------------------------- */

    function renderRoles(panel) {
        Object.entries(app.roles).forEach(([role, definition]) => {
            add(panel,
                h('h2', {}, definition.label, h('span', { class: 'kssctb-property' }, definition.property)),
                h('p', { class: 'kssctb-lead' }, definition.description),
                roleForm(role, 'common.' + role, 'roles')
            );
        });
    }

    /**
     * 著者・発行者・スポンサーの入力欄
     *
     * @param {string} role 役割
     * @param {string} path 設定の中の場所
     * @param {string} panel この欄があるタブ
     */
    function roleForm(role, path, panel) {
        const value = getIn(path);
        const label = app.roles[role].label;
        const rows = [
            row(path + '.kind', { label: label + 'の種類', property: '@type', help: '個人なら人物を、組織や会社なら名前やロゴを、このあとの欄で入れます。' },
                h('select', {
                    id: toId(path + '.kind'),
                    onchange: (event) => {
                        changeKind(value, event.target.value);
                        forgetErrors(path);
                        markDirty();
                        render(panel, event.target.id);
                    }
                }, Object.entries(app.kinds).map(([kind, text]) => choice(kind, text, value.kind)))
            )
        ];

        if (value.kind === 'Person') {
            rows.push(userRow(role, path, panel, value), contactRow(role, path, value));
            return h('div', {}, table(rows), roleOnlyValues(role, path, panel, value));
        }
        if (value.kind === 'none') {
            return table(rows);
        }

        const set = value.kind.toLowerCase();
        const values = value[set];
        const fields = Object.entries(app.entityFields);
        const toRow = ([key, field]) => row(path + '.' + set + '.' + key, field, input(path + '.' + set + '.' + key, field, showCount));
        const details = fields.filter(([, field]) => field.group === 'detail');
        const count = h('span', { class: 'kssctb-muted' });
        const showCount = () => {
            const filled = details.filter(([key]) => values[key]).length;
            count.textContent = filled ? filled + ' 項目 入力済み' : '任意';
        };
        showCount();
        const hasError = details.some(([key]) => errors[path + '.' + set + '.' + key]);

        if (!values.name) {
            rows.push(h('tr', {}, h('th', {}), h('td', {},
                h('button', {
                    type: 'button',
                    class: 'button',
                    onclick: () => {
                        fillWithSite(values);
                        forgetErrors(path + '.' + set + '.name');
                        markDirty();
                        render(panel, toId(path + '.' + set + '.name'));
                    }
                }, 'このサイトの名前・URL・ロゴを入れる')
            )));
        }
        return h('div', {},
            table(rows, fields.filter(([, field]) => field.group === 'basic').map(toRow)),
            h('details', { class: 'kssctb-details', open: hasError || openDetails.has(path), ontoggle: (event) => (event.target.open ? openDetails.add(path) : openDetails.delete(path)) },
                h('summary', {}, 'くわしい情報（住所・電話番号・代表者など）', count),
                table(details.map(toRow))
            )
        );
    }

    const openDetails = new Set();

    /**
     * 組織と会社を切り替えたとき、切り替えた先が空なら、入力した内容を引き継ぐ
     */
    function changeKind(value, kind) {
        const from = value.kind.toLowerCase();
        const to = kind.toLowerCase();
        const sets = ['organization', 'corporation'];
        if (sets.includes(from) && sets.includes(to) && !Object.values(value[to]).some(Boolean)) {
            value[to] = Object.assign({}, value[from]);
        }
        value.kind = kind;
    }

    function fillWithSite(values) {
        values.name = values.name || app.site.name;
        values.url = values.url || app.site.url;
        values.logo = values.logo || app.site.logo;
    }

    function userRow(role, path, panel, value) {
        const known = app.users.some((user) => user.id === value.user);
        const first = role === 'author' ? '記事の投稿者（記事ごとに変わる）' : '選んでください';
        return row(path + '.user', { label: '人物', help: role === 'author' ? 'いつも同じ人を著者にしたいときだけ、その人を選びます。' : '名前には、ユーザーの「ブログ上の表示名」を使います。' },
            [
                h('select', {
                    id: toId(path + '.user'),
                    onchange: (event) => {
                        selectUser(role, path, value, Number(event.target.value));
                        forgetErrors(path + '.user');
                        markDirty();
                        render(panel, event.target.id);
                    }
                },
                choice(0, first, value.user),
                app.users.map((user) => choice(user.id, user.name, value.user)),
                value.user && !known ? choice(value.user, 'もう登録されていない人', value.user) : null),
                known || (role === 'author' && !value.user)
                    ? h('button', {
                        type: 'button',
                        class: 'button',
                        onclick: () => {
                            currentPerson = value.user || currentPerson;
                            render('persons');
                            openTab('persons');
                        }
                    }, '写真・肩書などを入れる')
                    : null
            ]
        );
    }

    /**
     * 人物プロフィールの住所と電話番号を、発行者・スポンサーにも出すかを選ぶ欄（入っているときだけ）
     */
    function contactRow(role, path, value) {
        const person = persons[value.user] || {};
        const label = Object.entries(app.personFields)
            .filter(([key, field]) => field.private && person[key] && !value.person[key])
            .map(([, field]) => field.label).join('と');
        if (role === 'author' || !label) {
            return null;
        }
        return row(path + '.contact', {
            label: label,
            help: '「人物プロフィール」に入れた' + label + 'です。著者にはいつも出ますが、' + app.roles[role].label + 'には、チェックを付けたときだけ出します。'
        }, input(path + '.contact', { format: 'bool', checkbox: app.roles[role].label + 'にも出す' }));
    }

    /**
     * 人物を選び直す。前の人に使っていた内容は、元の人に戻したときのために覚えておく
     */
    function selectUser(role, path, value, user) {
        const contents = kept[path] = kept[path] || {};
        contents[value.user] = { person: value.person, unused: value.unused, contact: value.contact };
        // 発行者・スポンサーで、人を選ばずに入れてあった内容は、選んだ人に使う
        const first = !value.user && role !== 'author' ? value.person : {};
        const found = contents[user] && Object.keys(contents[user].person).length ? contents[user] : { person: first, unused: [] };
        value.user = user;
        value.person = found.person;
        value.unused = found.unused;
        value.contact = Boolean(contents[user] && contents[user].contact);
    }

    /**
     * 人物プロフィールとは別に、この役割にだけ入っている内容（1.0.3 までの画面で入れたもの）
     */
    function roleOnlyValues(role, path, panel, value) {
        const profile = persons[value.user] || {};
        // 人物プロフィールの住所と電話番号を使わない役割では、同じ値でも、この役割の値として出力する
        const isOwn = (key) => role !== 'author' && !value.contact && Boolean(app.personFields[key].private);
        // 人物プロフィールと同じ値は、人物プロフィールから出力するので、ここには並べない
        const keys = Object.keys(value.person).filter((key) => isOwn(key) || profile[key] !== value.person[key]);
        const isLost = Object.values(kept[path] || {}).some((content) => content.person !== value.person && Object.keys(content.person).length);
        const warning = isLost ? h('p', {}, '前に選んでいた人に使っていた内容は、このまま保存すると消えます。その人を選び直すと、元に戻ります。') : null;
        if (!keys.length) {
            return warning ? h('div', { class: 'kssctb-box' }, warning) : null;
        }
        const isUnpublished = (key) => (value.unused || []).includes(key);
        const part = (names, text) => (names.length ? [
            h('p', {}, text),
            h('dl', {}, names.map((key) => [h('dt', {}, app.personFields[key].label), h('dd', {}, value.person[key])]))
        ] : null);
        const used = keys.filter((key) => !isUnpublished(key));

        return h('div', { class: 'kssctb-box kssctb-old' },
            part(used, value.user
                ? '以前の画面で入れた次の内容を、人物プロフィールより優先して使っています。'
                : '以前の画面で入れた次の写真を、すべての投稿者に使っています。'),
            part(keys.filter(isUnpublished), '以前の画面で入れた次の内容は、ページに出していません。出すときは、「人物プロフィール」のタブに入れてください。'),
            warning,
            h('button', {
                type: 'button',
                class: 'button',
                onclick: () => {
                    value.person = {};
                    if (kept[path]) {
                        delete kept[path][value.user];
                    }
                    markDirty();
                    render(panel);
                }
            }, used.length ? 'この内容を消して、人物プロフィールを使う' : 'この内容を消す')
        );
    }

    /* ------------------------------------------------------------------
     * 人物プロフィール
     * ---------------------------------------------------------------- */

    function countFilled(id) {
        return Object.values(persons[id] || {}).filter(Boolean).length;
    }

    function renderPersons(panel) {
        const find = (id) => app.users.find((item) => item.id === id);
        const user = find(currentPerson) || find(state.common.author.user) || find(app.currentUser) || app.users[0];
        if (!user) {
            return;
        }
        currentPerson = user.id;
        // 何も入れていない人の分は、画面に送られてこない
        persons[user.id] = persons[user.id] || {};
        const total = Object.keys(app.personFields).length;

        add(panel,
            h('p', { class: 'kssctb-lead' }, '「個人」を選んだ著者・発行者・スポンサーに使う情報です。1 人につき 1 回入れれば、どのページでも使われます。'),
            table(
                h('tr', {},
                    h('th', { scope: 'row' }, h('label', { for: 'kssctb-person' }, '人物'), tip('投稿できる人・公開した記事がある人と、あなた自身を選べます。著者などに選んである人は、条件から外れても並びます。')),
                    h('td', {},
                        h('select', {
                            id: 'kssctb-person',
                            onchange: (event) => {
                                currentPerson = Number(event.target.value);
                                render('persons', 'kssctb-person');
                            }
                        }, app.users.map((item) => choice(item.id, item.name + '（入力済み ' + countFilled(item.id) + ' / ' + total + '）', user.id))),
                        user.canEdit ? externalLink(user.id === app.currentUser ? app.profileUrl : app.userEditUrl + user.id, '名前を変える') : null
                    )
                )
            )
        );

        if (!user.canEdit) {
            add(panel, h('div', { class: 'kssctb-box' }, h('p', {}, 'この人の情報を変える権限がありません。')));
        } else {
            const path = 'persons.' + user.id + '.';
            add(panel, table(Object.entries(app.personFields).map(([key, field]) => row(path + key, field, input(path + key, field)))));
        }
        add(panel, h('h2', {}, '全員に共通'), table(generalRows('persons', () => {})));
    }

    /* ------------------------------------------------------------------
     * タイプ別の設定
     * ---------------------------------------------------------------- */

    function renderTypes(panel) {
        Object.entries(app.types).forEach(([type, definition]) => {
            const targets = app.postTypes.filter((item) => state.postTypes[item.name] === type).map((item) => item.label);
            const isArchiveOnly = type === 'webpage' && !targets.length;
            if (type === 'webpage' && state.archives.length) {
                targets.push('一覧ページ');
            }
            // 種類が多いサイトでは、名前を並べると見出しより目立つので、数だけを出して、一覧は開いて見る
            const isMany = targets.length > 3;
            add(panel, h('h2', {}, definition.name, isMany ? null : h('span', { class: 'kssctb-muted' },
                targets.length ? '出力先: ' + targets.join('、') : 'いまは使っていません。「出力するページ」で選ぶと、ここで設定できます。'
            )));
            if (isMany) {
                add(panel, h('details', { class: 'kssctb-targets' },
                    h('summary', {}, '出力先: ' + targets[0] + 'など ' + targets.length + ' 種類のページ'),
                    h('ul', {}, targets.map((name) => h('li', {}, name)))
                ));
            }
            if (!targets.length) {
                return;
            }

            const values = state.types[type].values;
            const valuePath = 'types.' + type + '.values.';
            const fieldRows = Object.entries(definition.fields)
                .filter(([, field]) => !isArchiveOnly && (!field.depends || values[field.depends]))
                .map(([key, field]) => row(valuePath + key, field, input(valuePath + key, field, () => {
                    if (field.format === 'bool') {
                        render('types', toId(valuePath + key));
                    }
                })));
            // 一覧ページに出力するのは、発行者だけ
            const roles = Object.keys(app.roles).filter((role) => !isArchiveOnly || role === 'publisher');
            add(panel, table(fieldRows, roles.map((role) => overrideRow(type, role))));
        });
    }

    function overrideRow(type, role) {
        const label = app.roles[role].label;
        const overrides = state.types[type].overrides;
        const path = 'types.' + type + '.overrides.' + role;
        const id = toId(path);
        return h('tr', {},
            h('th', { scope: 'row' }, h('label', { for: id }, label), tip('ふつうは「共通の設定を使う」のままにします。' + app.types[type].name + ' のページだけ、違う' + label + 'にしたいときに変えます。')),
            h('td', {},
                h('select', {
                    id: id,
                    onchange: (event) => {
                        const common = JSON.stringify(state.common[role]);
                        if (event.target.value === 'own') {
                            overrides[role] = kept[path + '.own'] || JSON.parse(common);
                        } else {
                            // 共通と違う内容は、もう一度選んだときのために覚えておく
                            kept[path + '.own'] = JSON.stringify(overrides[role]) === common ? null : overrides[role];
                            delete overrides[role];
                        }
                        forgetErrors(path);
                        markDirty();
                        render('types', id);
                    }
                },
                choice('', '共通の設定を使う（' + describeRole(role, state.common[role]) + '）', overrides[role] ? 'own' : ''),
                choice('own', app.types[type].name + ' だけ別にする', overrides[role] ? 'own' : '')),
                overrides[role] ? h('div', { class: 'kssctb-own' }, roleForm(role, path, 'types')) : null
            )
        );
    }

    function describeRole(role, value) {
        if (value.kind === 'none') {
            return '出力しない';
        }
        if (value.kind === 'Person') {
            const user = app.users.find((item) => item.id === value.user);
            return user ? user.name : (role === 'author' && !value.user ? '記事の投稿者' : 'まだ選んでいません');
        }
        return value[value.kind.toLowerCase()].name || '名前がまだ空です';
    }

    /* ------------------------------------------------------------------
     * パンくずリスト・その他
     * ---------------------------------------------------------------- */

    function renderBreadcrumb(panel) {
        const example = h('p', { class: 'kssctb-example' });
        const refresh = () => {
            const names = [state.general.breadcrumb_home_name || 'ホーム'];
            if (state.general.breadcrumb_category_hierarchy) {
                names.push('親カテゴリー');
            }
            example.textContent = '例: ' + names.concat(['カテゴリー', '記事の題名']).join(' › ');
        };
        refresh();
        add(panel,
            table(generalRows('breadcrumb', (key) => {
                refresh();
                if (key === 'enable_breadcrumb') {
                    render('breadcrumb', toId('general.' + key));
                }
            })),
            state.general.enable_breadcrumb ? example : null
        );
    }

    function renderOther(panel) {
        const withPersons = h('input', { type: 'checkbox', id: 'kssctb-reset-persons' });
        add(panel,
            table(generalRows('other', () => {})),
            h('h2', {}, '設定を初期状態に戻す'),
            h('p', { class: 'kssctb-lead' }, 'この画面の設定をすべて消します。どのページにも出力しない状態になり、元には戻せません。'),
            h('p', {}, h('label', { class: 'kssctb-check' }, withPersons, '人物プロフィールも消す')),
            h('p', {}, h('button', { type: 'button', class: 'button kssctb-danger', id: 'kssctb-reset', onclick: () => resetSettings(withPersons.checked) }, '初期状態に戻す'))
        );
    }

    function resetSettings(withPersons) {
        const isAll = app.users.every((user) => user.canEdit);
        const target = withPersons ? 'すべての設定と、' + (isAll ? 'このサイトの全員の' : 'あなたが編集できる人の') + '人物プロフィール' : 'すべての設定';
        const shared = withPersons && app.isMultisite ? (isAll ? '著者・発行者・スポンサーに選んでいる人と、あなたの分も消えます。' : '') + 'ほかのサイトにも入っている人の分は、ほかのサイトからも消えます。' : '';
        const names = app.users.filter((user) => app.unmoved.includes(user.id)).map((user) => user.name + ' さん').join('、');
        const lost = names
            ? names + 'の肩書など、以前の画面で著者・発行者・スポンサーの欄に入れた内容も消えます（残すときは、編集する権限のある管理者が、先に「変更を保存」を押します）。'
            : '';
        const unsaved = !withPersons && changedPersons.size ? '人物プロフィールに入力して、まだ保存していない内容も消えます。' : '';
        if (isBusy || !window.confirm(target + 'を消します。' + lost + unsaved + shared + '元には戻せません。よろしいですか？')) {
            return;
        }
        // 終わるまで、消える内容を入力できないようにする
        const lock = (isLocked) => root.querySelectorAll('.kssctb-tabs, .kssctb-panel').forEach((area) => {
            stopInput(area, isLocked);
        });
        showStatus('初期状態に戻しています。');
        run(request('kssctb_reset_settings', { persons: withPersons ? '1' : '0' }).then((data) => {
            lock(false);
            receiveData(data);
        }, (error) => {
            lock(false);
            throw error;
        }));
        lock(true);
    }

    /* ------------------------------------------------------------------
     * 出力の確認
     * ---------------------------------------------------------------- */

    const preview = { groups: null, isFailed: false, url: '', isTyped: false, result: null, live: null, message: '', checkedCount: 0, number: 0 };

    function renderPreview(panel) {
        if (preview.groups === null) {
            add(panel, h('p', {}, h('span', { class: 'spinner is-active kssctb-spinner' }), 'ページの一覧を読み込んでいます。'));
            return;
        }
        const pageSelect = h('select', { id: 'kssctb-preview-page' },
            choice('', '選んでください', preview.isTyped ? '' : preview.url),
            preview.groups.map((group) => h('optgroup', { label: group.label },
                group.pages.map((page) => choice(page.url, page.label, preview.isTyped ? '' : preview.url))
            ))
        );
        const urlInput = h('input', { type: 'text', inputmode: 'url', id: 'kssctb-preview-url', value: preview.isTyped ? preview.url : '', placeholder: app.site.url + '...' });
        pageSelect.addEventListener('change', () => {
            urlInput.value = '';
            check(pageSelect.value, false);
        });
        const submit = () => {
            const typed = urlInput.value.trim();
            if (typed) {
                pageSelect.value = '';
            }
            const url = typed || pageSelect.value;
            check(url, Boolean(typed));
            if (!url) {
                preview.message = 'ページを選ぶか、URL を入れてください。';
                refreshPreview();
            }
        };
        urlInput.addEventListener('keydown', (event) => {
            if (event.key === 'Enter') {
                event.preventDefault();
                submit();
            }
        });

        const retryButton = h('button', { type: 'button', class: 'button', id: 'kssctb-preview-reload', onclick: () => loadPreviewPages('kssctb-preview-page') }, '一覧を読み込み直す');
        add(panel,
            table(
                h('tr', {},
                    h('th', { scope: 'row' }, h('label', { for: 'kssctb-preview-page' }, '確かめるページ'), tip('それぞれの種類の、新しい 5 ページと、一覧ページの見本を選べます。')),
                    h('td', {}, pageSelect, preview.isFailed ? retryButton : null)
                ),
                h('tr', {},
                    h('th', { scope: 'row' }, h('label', { for: 'kssctb-preview-url' }, 'ほかのページの URL'), tip('一覧に無いページは、このサイトの中の URL を入れて確かめます。')),
                    h('td', {}, urlInput, h('button', { type: 'button', class: 'button', onclick: submit }, '確かめる'))
                )
            ),
            h('div', { id: 'kssctb-preview-result' }, previewResult())
        );
    }

    function check(url, isTyped) {
        const number = ++preview.number;
        const update = (values) => {
            // 続けて選び直したとき、前のページの結果は使わない
            if (number === preview.number) {
                Object.assign(preview, values);
                refreshPreview();
            }
        };
        const problem = url ? findUrlProblem(url) : '';
        update({ url: url, isTyped: isTyped, result: null, live: null, message: problem, checkedCount: changeCount });
        if (!url || problem) {
            return;
        }
        if (new URL(url).origin !== window.location.origin) {
            update({ live: { error: 'ページとこの管理画面で、ドメインか「http」「https」が違うので、ここでは読み込めません。下のボタンから確かめてください。' } });
            return;
        }
        update({ message: '確かめています。' });

        const payload = getPayload();
        request('kssctb_check_settings', { payload: payload }).then((data) => {
            app.nonce = data.nonce;
            return readExpected(url, payload);
        }).then((result) => update({ result: result, message: '' })).catch((error) => {
            update({ message: error.message });
            if (error.errors && number === preview.number) {
                showStatus(error.message, 'error');
                showErrors(error.errors);
            }
        });
        readLivePage(url).then((live) => update({ live: live }));
    }

    function findUrlProblem(url) {
        if (!/^https?:\/\//i.test(url)) {
            return 'URL は https:// から始まる形で入れてください。';
        }
        try {
            const hosts = [new URL(app.site.url).host, window.location.host];
            return hosts.includes(new URL(url).host) ? '' : 'このサイトの中の URL を入れてください。';
        } catch (error) {
            return 'URL の形が正しくありません。';
        }
    }

    /**
     * いまの画面の設定をページへ送り、その設定で作った出力を受け取る
     */
    function readExpected(url, payload, isRetry) {
        const body = new FormData();
        body.append('kssctb_preview', app.nonce);
        body.append('payload', payload);
        const failure = 'このページからは、いまの設定での出力を受け取れませんでした。「変更を保存」を押してから、下の「実際のページ」で確かめてください。';
        // 転送先が別のサイトのこともあるので、設定を送るときは転送先へ進まない
        return window.fetch(url, { method: 'POST', body: body, credentials: 'same-origin', cache: 'no-store', redirect: 'manual' }).catch(() => {
            throw { message: failure };
        }).then((response) => {
            if (response.type === 'opaqueredirect' && !isRetry) {
                return findFinalUrl(url).then((finalUrl) => readExpected(finalUrl, payload, true));
            }
            return response.text().then((html) => {
                const script = parsePage(html).querySelector('script.kssctb-preview');
                if (!script) {
                    throw { message: failure };
                }
                return JSON.parse(script.textContent);
            });
        });
    }

    /**
     * 転送された先の、このサイトの中の URL（設定は送らずに調べる）
     */
    function findFinalUrl(url) {
        const failure = { message: 'このページは、別のサイトへ転送されます。いまの設定での出力は確かめられません。' };
        return window.fetch(url, { credentials: 'same-origin', cache: 'no-store' }).catch(() => {
            throw failure;
        }).then((response) => {
            if (new URL(response.url).origin !== window.location.origin) {
                throw failure;
            }
            return response.url;
        });
    }

    function parsePage(html) {
        return new DOMParser().parseFromString(html, 'text/html');
    }

    function refreshPreview() {
        const area = document.getElementById('kssctb-preview-result');
        if (area) {
            area.replaceChildren(...previewResult());
        }
    }

    function previewResult() {
        const nodes = [];
        if (preview.message) {
            nodes.push(h('p', { role: 'status' }, preview.message));
        }
        if (preview.result) {
            nodes.push(...expectedResult(preview.result));
        }
        if (preview.live) {
            nodes.push(...liveResult(preview.live));
        }
        return nodes;
    }

    function expectedResult(result) {
        const nodes = [h('h2', {}, 'いまの設定での出力', isDirty ? h('span', { class: 'kssctb-muted' }, 'まだ保存していない変更も入れています') : null)];
        if (!result.json) {
            nodes.push(h('p', {}, result.reason));
            return nodes;
        }
        if (result.notes.length) {
            nodes.push(h('ul', { class: 'kssctb-notes' }, result.notes.map((note) => h('li', {}, note))));
        }
        const copyButton = h('button', {
            type: 'button',
            class: 'button',
            onclick: () => copyText(result.json).then((done) => {
                copyButton.textContent = done ? 'コピーしました' : 'コピーできませんでした';
                window.setTimeout(() => {
                    copyButton.textContent = 'コードをコピー';
                }, 2000);
            })
        }, 'コードをコピー');
        nodes.push(
            h('pre', { class: 'kssctb-json', tabindex: '0', 'aria-label': '構造化データのコード' }, result.json),
            h('p', { class: 'kssctb-actions' }, copyButton)
        );
        return nodes;
    }

    function copyText(text) {
        if (navigator.clipboard && window.isSecureContext) {
            return navigator.clipboard.writeText(text).then(() => true, () => false);
        }
        const area = h('textarea', { class: 'screen-reader-text' });
        area.value = text;
        document.body.append(area);
        area.select();
        const done = document.execCommand('copy');
        area.remove();
        return Promise.resolve(done);
    }

    const ARTICLE_TYPES = ['Article', 'NewsArticle', 'BlogPosting', 'TechArticle', 'Report', 'ScholarlyArticle', 'SocialMediaPosting'];

    /**
     * 公開されているページを読み、中にある構造化データを集める
     */
    function readLivePage(url) {
        const load = (credentials) => window.fetch(url, { credentials: credentials, cache: 'no-store' });
        // サイト全体にパスワードが掛かっているときは、入力済みのパスワードで読む
        return load('omit').then((response) => (response.status === 401 ? load('same-origin') : response)).then((response) => {
            if (!response.ok) {
                return { error: 'ページを読み込めませんでした（' + response.status + '）。' };
            }
            return response.text().then((html) => {
                const page = parsePage(html);
                const script = page.querySelector('script.kssctb-schema');
                return {
                    movedTo: response.redirected ? response.url : '',
                    json: script ? script.textContent : '',
                    items: collectItems(page)
                };
            });
        }).catch(() => ({ error: 'ページを読み込めませんでした。' }));
    }

    /**
     * 公開されているページの出力が、いまの設定と違うときの知らせ
     */
    function findOldOutput(live) {
        if (isDirty || !preview.result || isSameJson(preview.result.json, live.json)) {
            return null;
        }
        return 'このページには、いまの設定がまだ反映されていません。キャッシュのプラグインやサーバーのキャッシュを消してから、もう一度確かめてください。';
    }

    /**
     * 開くたびに記事の並びが変わる一覧ページがあるので、一覧の中身は比べない
     */
    function isSameJson(first, second) {
        const read = (json) => (json ? JSON.stringify(JSON.parse(json, function (key, value) {
            const isList = key === 'hasPart' || (key === 'itemListElement' && this['@type'] === 'ItemList');
            return isList ? undefined : value;
        })) : '');
        try {
            return read(first) === read(second);
        } catch (error) {
            return false;
        }
    }

    function collectItems(page) {
        const items = [];
        const add = (node, isOurs) => {
            if (Array.isArray(node)) {
                node.forEach((child) => add(child, isOurs));
            } else if (node && typeof node === 'object') {
                if (Array.isArray(node['@graph'])) {
                    add(node['@graph'], isOurs);
                }
                if (node['@type']) {
                    items.push({
                        types: [].concat(node['@type']).map(String),
                        id: typeof node['@id'] === 'string' ? node['@id'] : '',
                        name: [node.headline, node.name].find((text) => typeof text === 'string') || '',
                        isOurs: isOurs
                    });
                }
            }
        };
        page.querySelectorAll('script[type="application/ld+json"]').forEach((script) => {
            const isOurs = script.classList.contains('kssctb-schema');
            try {
                add(JSON.parse(script.textContent), isOurs);
            } catch (error) {
                items.push({ types: ['読み取れないコード'], id: '', name: '', isOurs: isOurs });
            }
        });
        page.querySelectorAll('[itemscope][itemtype*="schema.org"]').forEach((node) => {
            if (!node.parentElement || !node.parentElement.closest('[itemscope]')) {
                items.push({ types: [node.getAttribute('itemtype').split('/').pop()], id: '', name: '', isOurs: false });
            }
        });
        return items;
    }

    function liveResult(live) {
        const nodes = [h('h2', {}, '実際のページ', h('span', { class: 'kssctb-muted' }, '公開されているページに、いま入っている構造化データ'))];
        if (live.error) {
            nodes.push(h('p', {}, live.error));
        } else {
            if (live.movedTo) {
                nodes.push(h('p', {}, '別の URL に転送されます: ' + live.movedTo));
            }
            [findOldOutput(live)].concat(findDuplicates(live.items)).filter(Boolean).forEach((message) => {
                nodes.push(h('div', { class: 'kssctb-box is-warning' }, h('p', {}, message)));
            });
            nodes.push(live.items.length
                ? h('table', { class: 'widefat striped kssctb-table' },
                    h('thead', {}, h('tr', {}, h('th', { scope: 'col' }, 'タイプ'), h('th', { scope: 'col' }, '名前'), h('th', { scope: 'col' }, '出しているもの'))),
                    h('tbody', {}, live.items.map((item) => h('tr', {},
                        h('td', {}, item.types.join('、')),
                        h('td', {}, item.name),
                        h('td', {}, item.isOurs ? 'このプラグイン' : 'テーマか、ほかのプラグイン')
                    )))
                )
                : h('p', {}, '構造化データは入っていません。'));
        }
        const encoded = encodeURIComponent(live.movedTo || preview.url);
        nodes.push(h('p', { class: 'kssctb-actions' },
            externalLink('https://search.google.com/test/rich-results?url=' + encoded, 'Google のリッチリザルト テストを開く'),
            externalLink('https://validator.schema.org/#url=' + encoded, 'Schema.org の検証ツールを開く'),
            tip('インターネットに公開しているページだけ調べられます。')
        ));
        return nodes;
    }

    function externalLink(url, label) {
        return h('a', { class: 'button', href: url, target: '_blank', rel: 'noopener' }, label, h('span', { class: 'dashicons dashicons-external', 'aria-hidden': 'true' }));
    }

    /**
     * 同じ役目の構造化データが、このプラグインのほかからも出ていないか
     *
     * 同じ @id が付いているものは、1 つの情報としてまとめて読まれるので数えない。
     */
    function findDuplicates(items) {
        const byPage = 'この種類のページを「出力するページ」のタブで「出力しない」にするか、もう一方を止めてください。';
        const byTab = '「パンくずリスト」のタブで出力をやめるか、もう一方を止めてください。';
        return [
            ['記事（Article など）', ARTICLE_TYPES, byPage],
            ['WebPage', ['WebPage'], byPage],
            ['CollectionPage', ['CollectionPage'], byPage],
            ['ProfilePage', ['ProfilePage'], byPage],
            ['パンくずリスト', ['BreadcrumbList'], byTab]
        ].map(([label, types, advice]) => {
            const found = items.filter((item) => item.types.some((type) => types.includes(type)));
            const ours = found.filter((item) => item.isOurs);
            const others = found.filter((item) => !item.isOurs && !(item.id && ours.some((own) => own.id === item.id)));
            return ours.length && others.length
                ? label + 'の構造化データが、テーマかほかのプラグインからも出ています。' + advice
                : null;
        }).filter(Boolean);
    }

    function loadPreviewPages(focusId) {
        if (preview.isLoading || (preview.groups !== null && !preview.isFailed)) {
            return;
        }
        if (preview.isFailed) {
            preview.groups = null;
            preview.message = '';
            render('preview');
        }
        preview.isLoading = true;
        request('kssctb_preview_pages', {}).then((data) => {
            preview.groups = data.groups;
            preview.isFailed = false;
        }).catch((error) => {
            preview.groups = [];
            preview.isFailed = true;
            preview.message = error.message;
        }).then(() => {
            preview.isLoading = false;
            render('preview', preview.isFailed && focusId ? 'kssctb-preview-reload' : focusId);
        });
    }

    /* ------------------------------------------------------------------
     * タブと描画
     * ---------------------------------------------------------------- */

    const renderers = {
        pages: renderPages,
        roles: renderRoles,
        persons: renderPersons,
        types: renderTypes,
        breadcrumb: renderBreadcrumb,
        preview: renderPreview,
        other: renderOther
    };

    function render(name, focusId) {
        const panel = root.querySelector('[data-panel="' + name + '"]');
        panel.replaceChildren();
        renderers[name](panel);
        if (panel.inert) {
            // 初期化を待つ間に描き直した欄も、使えないままにする
            stopInput(panel, true);
        }
        focusOn(focusId);
    }

    function focusOn(id) {
        const target = id ? document.getElementById(id) : null;
        if (target && target !== document.activeElement) {
            target.focus({ preventScroll: true });
        }
    }

    function getFocusId() {
        return root.contains(document.activeElement) ? document.activeElement.id : '';
    }

    function renderAll() {
        const focusId = getFocusId();
        Object.keys(renderers).forEach((name) => render(name));
        // 描き直すと操作の位置が外れるので、元の欄へ戻す
        focusOn(focusId);
    }

    function isTab(name) {
        return Object.keys(renderers).includes(name);
    }

    function openTab(name) {
        const slug = isTab(name) ? name : 'pages';
        root.querySelectorAll('.kssctb-tabs .nav-tab').forEach((tab) => {
            const isActive = tab.dataset.tab === slug;
            tab.classList.toggle('nav-tab-active', isActive);
            if (isActive) {
                tab.setAttribute('aria-current', 'page');
                // 開いているタブを説明しているページへ直接飛ばす
                root.querySelector('.kssctb-manual').href = root.dataset.manual + tab.dataset.manual;
            } else {
                tab.removeAttribute('aria-current');
            }
        });
        root.querySelectorAll('.kssctb-panel').forEach((panel) => {
            panel.hidden = panel.dataset.panel !== slug;
        });
        if (window.location.hash !== '#' + slug) {
            window.history.replaceState(null, '', '#' + slug);
        }
        if (slug === 'types' || slug === 'roles') {
            // ほかのタブで変えた内容（使うタイプ・共通の著者・人物プロフィールの電話番号など）を反映する
            render(slug, getFocusId());
        }
        if (slug === 'preview') {
            loadPreviewPages();
            // 前に確かめたあとで設定を変えていたら、もう一度確かめる
            if (preview.url && preview.checkedCount !== changeCount) {
                check(preview.url, preview.isTyped);
            }
        }
    }

    function getOpenTab() {
        return root.querySelector('.kssctb-panel:not([hidden])').dataset.panel;
    }

    /* ------------------------------------------------------------------
     * 通信
     * ---------------------------------------------------------------- */

    function request(action, data, isRetry) {
        const body = new FormData();
        body.append('action', action);
        body.append('nonce', app.nonce);
        Object.entries(data).forEach(([key, value]) => body.append(key, value));
        return window.fetch(app.ajaxUrl, { method: 'POST', body: body, credentials: 'same-origin' })
            .then((response) => response.json())
            .catch(() => {
                throw { message: '通信できませんでした。ログインし直すか、時間をおいて、もう一度お試しください。' };
            })
            .then((result) => {
                if (result && result.success) {
                    return result.data;
                }
                const problem = (result && result.data) || {};
                if (problem.code === 'expired' && !isRetry) {
                    app.nonce = problem.nonce;
                    return request(action, data, true);
                }
                throw { message: problem.message || 'ログインが切れています。別のタブでログインし直してから、もう一度お試しください。', errors: problem.errors, code: problem.code };
            });
    }

    function getPayload() {
        const changed = {};
        changedPersons.forEach((id) => {
            changed[id] = persons[id];
        });
        return JSON.stringify(Object.assign({}, state, { persons: changed }));
    }

    function run(promise) {
        const focusId = getFocusId();
        isBusy = true;
        saveButton.disabled = true;
        return promise.catch((error) => {
            showStatus(error.message, 'error');
            if (error.errors) {
                showErrors(error.errors);
            }
        }).then(() => {
            isBusy = false;
            saveButton.disabled = false;
            // 押したボタンを止めたり、画面を描き直したりして、操作の位置が外れたままなら元に戻す
            if (document.activeElement === document.body) {
                focusOn(focusId);
            }
        });
    }

    function save() {
        if (isBusy) {
            return;
        }
        showStatus('保存しています。');
        const sentCount = changeCount;
        const sentPersons = Array.from(changedPersons);
        const values = { payload: getPayload(), versions: JSON.stringify(app.versions), overwrite: '' };
        run(request('kssctb_save_settings', values).catch((error) => {
            if (error.code !== 'conflict') {
                throw error;
            }
            if (!window.confirm(error.message)) {
                throw { message: 'まだ保存していません。別の画面での変更を見るときは、このページを読み込み直してください。' };
            }
            values.overwrite = '1';
            return request('kssctb_save_settings', values);
        }).then((data) => {
            if (sentCount === changeCount) {
                receiveData(data);
            } else {
                // 返事を待っている間に入力した内容を、消さずに残す。印は、保存した分だけを新しくする（ほかの人の分は、
                // 画面に出ている内容の印のままにして、別の画面で変わっていたら、次に保存するときに知らせる）
                app.versions.settings = data.versions.settings;
                sentPersons.forEach((id) => {
                    app.versions[id] = data.versions[id];
                });
                showStatus(data.message + 'そのあとに変えた内容は、まだ保存していません。', 'dirty');
            }
        }));
    }

    function receiveData(data) {
        state = data.state;
        persons = data.persons;
        ['users', 'unmoved', 'versions', 'postTypes', 'archives'].forEach((name) => {
            app[name] = data[name];
        });
        changedPersons = new Set();
        kept = {};
        errors = {};
        isDirty = false;
        changeCount++;
        renderAll();
        openTab(getOpenTab());
        showStatus(data.message, 'success');
    }

    /**
     * 直してほしい項目に文を出し、最初の項目を開く
     */
    function showErrors(found) {
        errors = found;
        const first = Object.keys(found)[0];
        const person = /^persons\.(\d+)/.exec(first);
        if (person) {
            currentPerson = Number(person[1]);
        }
        renderAll();
        const find = () => root.querySelector('[data-path="' + first + '"]');
        if (!find()) {
            showStatus(found[first], 'error');
            return;
        }
        openTab(find().closest('.kssctb-panel').dataset.panel);
        // タブを開くと描き直すことがあるので、開いてから探す
        const item = find();
        item.scrollIntoView({ block: 'center' });
        const control = item.querySelector('input, textarea, select');
        if (control) {
            control.focus({ preventScroll: true });
        }
    }

    /**
     * 欄とボタンを使えないようにする・元に戻す
     */
    function stopInput(area, isStopped) {
        area.inert = isStopped;
        // inert が無い古いブラウザーでは、欄とボタンを 1 つずつ止め、タブも押せないようにする
        if (!('inert' in HTMLElement.prototype)) {
            area.querySelectorAll('button, input, select, textarea').forEach((control) => {
                control.disabled = isStopped;
            });
            area[isStopped ? 'addEventListener' : 'removeEventListener']('click', stopEvent, true);
        }
    }

    function stopEvent(event) {
        event.preventDefault();
        event.stopPropagation();
    }

    /* ------------------------------------------------------------------
     * はじめの処理
     * ---------------------------------------------------------------- */

    root.querySelector('.kssctb-tabs').addEventListener('click', (event) => {
        const tab = event.target.closest('.nav-tab');
        if (tab) {
            event.preventDefault();
            openTab(tab.dataset.tab);
        }
    });
    window.addEventListener('hashchange', () => {
        const name = window.location.hash.slice(1);
        // 「メインコンテンツへスキップ」など、タブではない # もある
        if (isTab(name)) {
            openTab(name);
        }
    });
    ['mouseover', 'focusin'].forEach((name) => root.addEventListener(name, (event) => {
        if (event.target.matches('.kssctb-tip')) {
            placeTip(event.target);
        }
    }));
    window.addEventListener('beforeunload', (event) => {
        if (isDirty) {
            event.preventDefault();
            event.returnValue = '';
        }
    });
    saveButton.addEventListener('click', save);

    renderAll();
    openTab(window.location.hash.slice(1));
})(window.jQuery);
