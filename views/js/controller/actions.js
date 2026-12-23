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
 * @author Juan Luis Gutierrez Dos Santos <juanluis.gutierrezdossantos@taotesting.com>
 */

define([
    'lodash',
    'jquery',
    'i18n',
    'layout/actions/binder',
    'uri',
    'layout/section',
    'core/request',
    'ui/taskQueue/taskQueue',
    'core/router',
    'core/logger',
    'ui/feedback',
    'ui/dialog/confirm',
    'ui/dialog/alert',
    'util/url',
    'taoMediaManager/controller/contextType',
    'tpl!taoMediaManager/qtiCreator/tpl/relatedItemsPopup',
    'tpl!taoMediaManager/qtiCreator/tpl/relatedItemsClassPopup',
    'tpl!taoMediaManager/qtiCreator/tpl/forbiddenClassAction',
    'css!taoMediaManagerCss/media.css'
], function (
    _,
    $,
    __,
    binder,
    uri,
    section,
    request,
    taskQueue,
    router,
    loggerFactory,
    feedback,
    confirmDialog,
    alertDialog,
    urlUtil,
    getContextType,
    relatedItemsPopupTpl,
    relatedItemsClassPopupTpl,
    forbiddenClassActionTpl
) {
    'use strict';
    const overloadLimit = 15;
    const logger = loggerFactory('taoMediaManager/manageMedia');

    binder.register('bulkDuplicate', function bulkDuplicate(actionContexts) {
        const tree = actionContexts && actionContexts.tree;
        const contexts = _.castArray(actionContexts || []);
        const ids = contexts.map(context => ({
            id: context.id,
            signature: context.signature,
            classUri: context.classUri ? uri.decode(context.classUri) : undefined
        }));

        if (!ids.length) {
            feedback().error(__('Select at least one asset to duplicate.'));
            return Promise.reject(new Error(__('No assets selected.')));
        }

        return new Promise((resolve, reject) => {
            confirmDialog(
                `<h2>${__('Duplicate selected assets?')}</h2><p>${__('Duplicates will appear alongside the originals.')}</p>`,
                resolve,
                () => reject(new Error(__('Duplication cancelled.'))),
                { buttons: { labels: { ok: __('Duplicate'), cancel: __('Cancel') } } }
            );
        }).then(() => request({
            url: this.url,
            method: 'POST',
            data: { ids },
            dataType: 'json'
        })).then(response => {
            const task = response && response.success && response.data && response.data.task;
            if (!task || !task.id) {
                throw new Error(response && response.errorMessage || __('Unable to queue asset duplication.'));
            }
            const selection = tree && $(tree).data('jstreeBulkSelection');
            if (selection) {
                selection.clearSelection();
            }
            const queuedTask = Object.assign({}, task, {
                status: task.status === 'Queued' ? 'created' : task.status,
                taskLabel: task.taskLabel || __('Duplicate %d assets', ids.length)
            });
            const refreshTree = completedTask => {
                if (completedTask.id !== queuedTask.id) {
                    return;
                }
                taskQueue.off('multitaskstatuschange', refreshTree);
                if (completedTask.status === 'completed' && tree) {
                    $(tree).trigger('refresh.taotree');
                }
            };
            taskQueue.on('multitaskstatuschange', refreshTree);
            const infoBox = feedback(null, { encodeHtml: false, timeout: { info: 8000 } })
                .info(__('Task %s has been moved to the background.', queuedTask.taskLabel));
            taskQueue.trigger('taskcreated', { task: queuedTask, sourceDom: infoBox.getElement() });
            return response;
        }).catch(error => {
            feedback().error(error.message || __('Unable to queue asset duplication.'));
            throw error;
        });
    });

    binder.register('newSharedStimulus', function instanciate(actionContext) {
        const self = this;
        const classUri = uri.decode(actionContext.classUri);

        return request({
            url: self.url,
            data: JSON.stringify({ classUri: classUri }),
            method: 'POST'
        })
            .then(function (response) {
                //backward compat format for jstree
                if (actionContext.tree) {
                    $(actionContext.tree).trigger('addnode.taotree', [
                        {
                            uri: uri.decode(response.data.id),
                            label: response.data.name,
                            parent: uri.decode(actionContext.classUri),
                            cssClass: 'node-instance'
                        }
                    ]);
                }

                //return format (resourceSelector)
                return {
                    uri: uri.decode(response.data.id),
                    label: response.data.name,
                    classUri: uri.decode(actionContext.classUri),
                    type: 'instance'
                };
            })
            .catch(err => {
                if (!_.isUndefined(err.message)) {
                    feedback().error(err.message);
                }
                logger.error(err);
            });
    });
    binder.register('sharedStimulusAuthoring', function sharedStimulusAuthoring(actionContext) {
        section
            .updateContentBlock('')
            .create({
                id: 'authoring',
                name: __('Authoring'),
                url: this.url,
                content: ' ',
                visible: false
            })
            .show();
        const $panel = $('#panel-authoring');
        $panel.attr('data-id', actionContext.id);
        $panel.attr('data-uri', actionContext.uri);
        // duplicate behaviour of $doc.ajaxComplete in tao/views/js/controller/backoffice.js
        // as in old way - request html from server
        router.dispatch(`${this.url}?id=${actionContext.id}`);
    });
    binder.register('deleteSharedStimulus', function remove(actionContext) {
        const self = this;
        const contextType = getContextType(actionContext);
        let data = {};
        let mediaRelationsData = {type: 'media'};

        if (contextType === 'instance') {
            mediaRelationsData.sourceId = actionContext.id
        } else {
            mediaRelationsData.classId = actionContext.id
        }
        data.uri        = uri.decode(actionContext.uri);
        data.classUri   = uri.decode(actionContext.classUri);
        data.id         = actionContext.id;
        data.signature  = actionContext.signature;
        return new Promise(function (resolve, reject) {
            request({
                url: urlUtil.route('index', 'ResourceRelations', 'tao'),
                data: mediaRelationsData,
                method: 'GET',
                noToken: true
            }).then(function (responseRelated) {
                let message;
                const haveItemReferences = responseRelated.data.relations;
                const name = $('a.clicked', actionContext.tree).text().trim();
                if (contextType === 'instance') {
                    if (haveItemReferences.length === 0) {
                        message = `${__('Are you sure you want to delete this')} <b>${name}</b>?`;
                        callConfirmModal(actionContext, message, self.url, data, resolve, reject);
                    } else {
                        let itemList = haveItemReferences;
                        if (itemList.length > overloadLimit) {
                            itemList = haveItemReferences.slice(0, overloadLimit);
                        }
                        message = relatedItemsPopupTpl({
                            name,
                            inUsageMessage:  __('This "%s" is currently used in %d item(s)', name, haveItemReferences.length),
                            items: itemList,
                            overload: haveItemReferences.length > overloadLimit
                        });
                        callAlertModal(actionContext, message, self.url, data, resolve, reject);
                    }
                } else {
                    if (haveItemReferences.length === 0) {
                        message = `${__('Are you sure you want to delete this class and all of its content?')}`;
                        callConfirmModal(actionContext, message, self.url, data, resolve, reject);
                    } else if (haveItemReferences.length !== 0) {
                        let itemList = haveItemReferences;
                        if (itemList.length > overloadLimit) {
                            itemList = haveItemReferences.slice(0, overloadLimit);
                        }

                        message = relatedItemsClassPopupTpl({
                            name,
                            number: haveItemReferences.length,
                            items: itemList,
                            overload: haveItemReferences.length > overloadLimit
                        });
                        callAlertModal(actionContext, message, self.url, data, resolve, reject);
                    }
                }
            }).catch(errorObject => {
                let message;
                if (contextType === 'class' && _.get(errorObject, 'response.code') === 999) {
                    message = forbiddenClassActionTpl();
                }
                callAlertModal(actionContext, message, reject)
            });
        });
    });

    function callConfirmModal(actionContext, message, url, data, resolve, reject) {
        confirmDialog(
            message,
            () => accept(actionContext, url, data, resolve, reject),
            () => cancel(reject)
        );
    }

    function callAlertModal(actionContext, message, reject) {
        alertDialog(
            message,
            () => cancel(reject)
        );
    }

    function accept(actionContext, url, data, resolve, reject) {
        return request({
            url: url,
            method: 'POST',
            data: data,
            dataType: 'json'
        }).then(function (response) {
            if (response.success && response.deleted) {
                feedback().success(response.message || __('Resource deleted'));

                if (actionContext.tree) {
                    $(actionContext.tree).trigger('removenode.taotree', [
                        {
                            id: actionContext.uri || actionContext.classUri
                        }
                    ]);
                }
                return resolve({
                    uri: actionContext.uri || actionContext.classUri
                });
            } else {
                if (response.success && !response.deleted) {
                    $(actionContext.tree).trigger('refresh.taotree');
                    reject(response.msg
                           || response.message
                           || __('Unable to delete the selected resource because you do not have the required rights to delete part of its content.'));
                }

                reject(response.msg
                       || response.message
                       || __('Unable to delete the selected resource'));
            }
        });
    }

    function cancel(reject) {
        reject({ cancel: true });
    }
});
