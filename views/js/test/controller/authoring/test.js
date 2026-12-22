define(['jquery', 'context', 'core/eventifier'], function ($, context, eventifier) {
    'use strict';

    QUnit.test('routed Passage Authoring requires both permissions for external preview', async assert => {
        const passageId = 'https://example.test/ontologies/tao.rdf#passage';
        const originalUrl = context.previewerExternalFeUrl;
        const originalFlags = context.featureFlags;
        context.previewerExternalFeUrl = 'https://previewer.example.test';
        context.featureFlags = { ...originalFlags, FEATURE_FLAG_TAO_ADVANCE_EXTERNAL_ITEM_PREVIEWER: true };
        context.featureFlags.FEATURE_FLAG_TAO_CG_ONLY = false;

        const loads = [];
        const launches = [];
        let saves = 0;
        let response;
        let editorStarted;
        const previewModule = 'taoMediaManager/qtiCreator/plugins/menu/preview';

        define('taoMediaManager/controller/actions', [], () => ({}));
        define('tao/ckeditor/wproofreaderBootstrap', [], () => ({}));
        define('core/dataProvider/request', [], () => (url, params) => {
            loads.push({ url, params });
            return Promise.resolve(response);
        });
        define('taoItems/previewer/factory', [], () => (provider, id, state) => {
            launches.push({ provider, id, state });
            $(document).trigger('nuipreviewerror', new Error('test preview finished'));
            return Promise.resolve();
        });
        define('taoMediaManager/previewer/adapter/item/qtiSharedStimulusItem', [], () => ({
            init(id) {
                launches.push({ provider: 'legacy', id });
            }
        }));
        define('ui/feedback', [], () => () => ({ error() {} }));
        define('taoMediaManager/qtiCreator/component/sharedStimulusAuthoring', [previewModule], previewFactory => {
            return ($panel, config) => {
                const host = eventifier({
                    getConfig: () => config,
                    getSharedStimulusId: () => config.properties.id
                });
                host.on('save', () => { saves++; });
                const plugin = previewFactory(host, { getMenuArea: () => $panel });
                plugin.init().then(() => plugin.render()).then(() => editorStarted(plugin));
                return eventifier({});
            };
        });

        try {
            const router = await new Promise((resolve, reject) => require(['core/router'], resolve, reject));
            const route = `${location.origin}/taoMediaManager/MediaManager/authoring`;

            async function openAuthoring(previewPermission, externalPreviewAllowed) {
                response = { permissions: previewPermission ? ['READ'] : [], externalPreviewAllowed };
                const $panel = $('<div id="panel-authoring">').attr('data-id', passageId);
                $('#qunit-fixture').empty().append($panel);
                const started = new Promise(resolve => {
                    editorStarted = resolve;
                });
                await router.dispatchUrl(route);
                const plugin = await started;
                $panel.find('[data-testid="preview-the-asset"]').trigger('click');
                await plugin.destroy();
            }

            await openAuthoring(true, true);
            assert.deepEqual(launches, [{ provider: 'qtiItemNUI', id: passageId, state: {} }], 'the external preview gets the saved URI and no draft state');
            assert.deepEqual(loads[0].params, { id: passageId, includePreviewAvailability: 1 }, 'the routed editor requests eligibility from SharedStimulus/get');

            await openAuthoring(true, false);
            assert.deepEqual(launches[1], { provider: 'legacy', id: passageId }, 'token-route denial keeps the legacy preview');

            await openAuthoring(false, true);
            assert.strictEqual(launches.length, 2, 'no preview can launch without passage preview permission');
            assert.strictEqual(loads.length, 3, 'only the three authoring requests are made');
            assert.strictEqual(saves, 0, 'preview does not emit a save event');
        } finally {
            context.previewerExternalFeUrl = originalUrl;
            context.featureFlags = originalFlags;
        }
    });
});
