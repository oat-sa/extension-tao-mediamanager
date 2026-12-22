
/**
 * This program is free software; you can redistribute it and/or
 * modify it under the terms of the GNU General Public License
 * as published by the Free Software Foundation; under version 2
 * of the License (non-upgradable).
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 * GNU General Public License for more details.
 *
 * You should have received a copy of the GNU General Public License
 * along with this program; if not, write to the Free Software
 * Foundation, Inc., 51 Franklin Street, Fifth Floor, Boston, MA  02110-1301, USA.
 *
 * Copyright (c) 2020 (original work) Open Assessment Technologies SA ;
 */

/**
 * Launches a preview of the saved passage.
 *
 * @author Juan Luis Gutierrez Dos Santos <juanluis.gutierrezdossantos@taotesting.com>
 */

define([
    'jquery',
    'i18n',
    'context',
    'core/plugin',
    'ui/hider',
    'ui/feedback',
    'layout/loading-bar',
    'taoItems/previewer/factory',
    'taoMediaManager/previewer/adapter/item/qtiSharedStimulusItem',
    'tpl!taoQtiItem/qtiCreator/plugins/button',
], function($, __, context, pluginFactory, hider, feedback, loadingBar, itemPreviewerFactory, legacyPreviewer, buttonTpl) {
    'use strict';

    function closeExternalPreview(plugin) {
        if (plugin.externalPreviewWrapper?.isConnected) {
            $(document).trigger('nuipreviewclose');
            loadingBar.stop();
        }
    }

    function launchExternalPreview(plugin, id, options) {
        try {
            new URL(context.previewerExternalFeUrl);
        } catch (error) {
            feedback().error(__('External previewer URL is not defined or not a valid URL'));
            return;
        }

        plugin.launching = true;
        plugin.disable();
        const $document = $(document);
        const finishLaunch = () => {
            plugin.launching = false;
            observer.disconnect();
            $document.off('nuipreviewerror.passagePreview', failLaunch);
            if (!plugin.destroyed) {
                plugin.enable();
            }
        };
        const failLaunch = (event, error) => {
            finishLaunch();
            if (!plugin.destroyed) {
                feedback().error(error?.message || __('Unable to load passage preview'));
            }
        };
        // The shared adapter installs its own lifecycle handlers after obtaining tokens and mounting the iframe.
        const observer = new MutationObserver(() => {
            const wrapper = document.getElementById('preview-wrapper');
            if (wrapper?.querySelector('#nui-external-preview-iframe')) {
                plugin.externalPreviewWrapper = wrapper;
                finishLaunch();
                if (plugin.destroyed) {
                    closeExternalPreview(plugin);
                }
            }
        });
        observer.observe(document.body, { childList: true });
        $document.one('nuipreviewerror.passagePreview', failLaunch);
        itemPreviewerFactory('qtiItemNUI', id, {}, options).catch(error => failLaunch(null, error));
    }

    /**
     * Returns the configured plugin
     * @returns {Function} the plugin
     */
    return pluginFactory({
        name : 'preview',

        /**
         * Initialize the plugin (called during itemCreator's init)
         */
        init() {
            const SharedStimulusCreator = this.getHost();
            const { previewEnabled, externalPreviewAllowed } = SharedStimulusCreator.getConfig().properties;

            if (previewEnabled) {
                //creates the preview button
                this.$element = $(buttonTpl({
                    icon: 'preview',
                    title: __('Preview the item'),
                    text: __('Preview'),
                    cssClass: 'preview-trigger',
                    testId: 'preview-the-asset'
                })).on('click', e => {
                    e.preventDefault();
                    if (this.launching || document.getElementById('nui-external-preview-iframe')) {
                        return;
                    }
                    $(document).trigger('open-preview.qti-item');
                    const id = SharedStimulusCreator.getSharedStimulusId();
                    const options = { readOnly: false, fullPage: true };
                    if (
                        externalPreviewAllowed &&
                        context?.previewerExternalFeUrl &&
                        context.featureFlags?.FEATURE_FLAG_TAO_ADVANCE_EXTERNAL_ITEM_PREVIEWER &&
                        !context.featureFlags.FEATURE_FLAG_TAO_CG_ONLY
                    ) {
                        launchExternalPreview(this, id, options);
                    } else {
                        legacyPreviewer.init(id, options);
                    }
                });
            }
        },

        /**
         * Initialize the plugin (called during SharedStimulusCreator's render)
         */
        render() {
            //attach the element to the menu area
            const $container = this.getAreaBroker().getMenuArea();
            $container.append(this.$element);
        },

        /**
         * Called during the SharedStimulusCreator's destroy phase
         */
        destroy() {
            this.destroyed = true;
            closeExternalPreview(this);
            this.$element?.remove();
        },

        /**
         * Enable the button
         */
        enable() {
            this.$element
                .removeProp('disabled')
                .removeClass('disabled');
        },

        /**
         * Disable the button
         */
        disable() {
            this.$element
                .prop('disabled', true)
                .addClass('disabled');
        },

        /**
         * Show the button
         */
        show() {
            hider.show(this.$element);
        },

        /**
         * Hide the button
         */
        hide() {
            hider.hide(this.$element);
        }
    });
});
