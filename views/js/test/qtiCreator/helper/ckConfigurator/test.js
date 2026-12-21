define([
    'jquery',
    'taoMediaManager/qtiCreator/helper/ckConfigurator',
    'taoMediaManager/qtiCreator/editor/ckEditor/htmlEditor',
    'ckeditor',
    'util/url',
    'lib/jquery.mockjax/jquery.mockjax',
    'css!taoMediaManagerCss/media.css',
    'css!taoQtiItemCss/item-creator.css',
    'css!taoQtiItemCss/qti-runner.css'
], function($, ckConfigurator, htmlEditor, ckEditor, urlUtil) {
    'use strict';

    const editor = ckEditor.replace('editor1');
    editor.config = ckConfigurator.getConfig(editor);

    QUnit.module('API');

    QUnit.test('module', assert => {
        const ready = assert.async();
        assert.expect(2);
        assert.equal(typeof editor.config, 'object', 'ckConfigurator.getConfig generate an object');
        assert.equal(editor.config.removePlugins, 'taoqtiinclude', 'plugin taoqtiinclude was removed');
        ready();
    });

    QUnit.test('Only a Passage authoring canvas can toggle inherited heading weight', async assert => {
        $.mockjax({
            url: urlUtil.route('index', 'Languages', 'tao'),
            responseText: { success: true, data: [{ code: 'en-gb', label: 'English (UK)', orientation: 'ltr' }] }
        });

        for (const isPassageCanvas of [true, false]) {
            const $panel = $('<div id="item-editor-panel"><div id="item-editor-scroll-inner"></div></div>')
                .appendTo('#qunit-fixture');
            const $canvas = $panel.find('#item-editor-scroll-inner')
                .toggleClass('tao-advance-passage-authoring', isPassageCanvas);
            const $widget = $('<div class="tao-scope qti-item item-editor-item widget-textBlock" ' +
                'data-html-editable-container="true"><div data-html-editable="true"><h1>' +
                '<em>Selected</em> and untouched</h1></div></div>').appendTo($canvas);

            try {
                await htmlEditor.buildEditor($widget, {});
                const inlineEditor = $widget.find('[data-html-editable]').data('editor');
                const selectText = selector => {
                    const range = inlineEditor.createRange();
                    range.selectNodeContents(inlineEditor.editable().findOne(selector));
                    inlineEditor.focus();
                    inlineEditor.getSelection().selectRanges([range]);
                    inlineEditor.selectionChange(true);
                };
                const command = inlineEditor.getCommand('bold');
                selectText('em');
                assert.strictEqual(command.state, isPassageCanvas ? ckEditor.TRISTATE_ON : ckEditor.TRISTATE_OFF);
                inlineEditor.execCommand('bold');

                if (isPassageCanvas) {
                    const regular = inlineEditor.editable().findOne('em span');
                    assert.strictEqual(regular?.getComputedStyle('font-weight'), '400');
                    assert.strictEqual(regular?.getText(), 'Selected');
                    assert.strictEqual(inlineEditor.editable().findOne('h1').getComputedStyle('font-weight'), '700');
                    const savedHtml = inlineEditor.getData();
                    await new Promise(resolve => inlineEditor.setData(savedHtml, { callback: resolve }));
                    selectText('em');
                    assert.strictEqual(command.state, ckEditor.TRISTATE_OFF, 'saved regular text reopens with Bold off');
                    inlineEditor.execCommand('bold');
                    assert.notOk(inlineEditor.editable().findOne('em span'), 're-enabling Bold restores inheritance');

                    await new Promise(resolve => inlineEditor.setData(
                        '<h1><em><span style="font-weight: normal">First</span></em> ' +
                            '<strong><span style="font-weight: 400">Second</span></strong></h1>',
                        { callback: resolve }
                    ));
                    selectText('h1');
                    assert.strictEqual(command.state, ckEditor.TRISTATE_OFF, 'the selected heading starts with regular text');
                    inlineEditor.execCommand('bold');
                    const weights = ['em', 'strong'].map(selector => {
                        const emphasis = inlineEditor.editable().findOne(selector).$;
                        const spans = emphasis.querySelectorAll('span');
                        return getComputedStyle(spans[spans.length - 1] || emphasis).fontWeight;
                    });
                    assert.deepEqual(weights, ['700', '700'], 'Bold applies across both forms of regular weight');
                } else {
                    assert.ok(inlineEditor.editable().findOne('em strong, strong em'), 'outside Passage Authoring, Bold uses stock markup');
                }
            } finally {
                await htmlEditor.destroyEditor($widget);
                $panel.remove();
            }
        }
    });

    QUnit.module('Visual Test');

    QUnit.test('Display and play', assert => {
        const ready = assert.async();
        assert.expect(1);

        assert.ok(true);

        ready();
    });
});
