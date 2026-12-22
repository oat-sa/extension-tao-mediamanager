/* eslint-disable no-undef */
(function() {
    'use strict';

    const state = window.bulkDuplicateActionMocks = {
        handlers: {},
        confirmAccept: null,
        requestPromise: null,
        errors: [],
        taskEvents: [],
        requests: [],
        listeners: {},
        confirmCancel: null,
        reset: function() {
            this.confirmAccept = null;
            this.requestPromise = null;
            this.errors = [];
            this.taskEvents = [];
            this.requests = [];
            this.listeners = {};
            this.confirmCancel = null;
        }
    };

    define('taoMediaManager/test/controller/actions/binderMock', [], function() {
        return {
            register: function(name, handler) {
                state.handlers[name] = handler;
            }
        };
    });

    define('taoMediaManager/test/controller/actions/requestMock', [], function() {
        return function(options) {
            state.requests.push(options);
            return state.requestPromise;
        };
    });

    define('taoMediaManager/test/controller/actions/confirmMock', [], function() {
        return function(message, accept, cancel) {
            state.confirmAccept = accept;
            state.confirmCancel = cancel;
        };
    });

    define('taoMediaManager/test/controller/actions/feedbackMock', [], function() {
        const api = {
            error: function(message) {
                state.errors.push(message);
            },
            info: function() {
                return { getElement: function() { return document.createElement('div'); } };
            }
        };

        return function() {
            return api;
        };
    });

    define('taoMediaManager/test/controller/actions/taskQueueMock', [], function() {
        return {
            on: function(name, handler) { state.listeners[name] = handler; },
            off: function(name) { delete state.listeners[name]; },
            trigger: function(name, data) {
                state.taskEvents.push({ name: name, data: data });
            }
        };
    });
})();

define('taoMediaManager/test/controller/actions/emptyMock', [], function() { return {}; });
define('taoMediaManager/test/controller/actions/loggerMock', [], function() { return function() { return {}; }; });
