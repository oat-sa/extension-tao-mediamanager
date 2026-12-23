define(['jquery', 'uri', 'taoMediaManager/controller/actions'], function($, uri) {
    'use strict';
    const state = window.bulkDuplicateActionMocks;
    let tree;
    let clearCount;
    let refreshCount;
    let contexts;

    function run(response) {
        state.requestPromise = Promise.resolve(response);
        return state.handlers.bulkDuplicate.call({url: '/bulkDuplicate'}, contexts);
    }

    function expectRejection(assert, promise, verify) {
        const done = assert.async();
        promise.then(function() {
            assert.ok(false, 'action must reject');
            done();
        }, function() {
            verify();
            done();
        });
    }

    QUnit.module('bulk duplicate assets', {
        beforeEach: function() {
            state.reset();
            tree = document.createElement('div');
            clearCount = 0;
            refreshCount = 0;
            $(tree).data('jstreeBulkSelection', {clearSelection: function() { clearCount++; }});
            $(tree).on('refresh.taotree', function() { refreshCount++; });
            contexts = [{id: 'item-1', signature: 'one'}, {id: 'class-1', signature: 'two', classUri: uri.encode('http://example.com/class')}];
            contexts.tree = tree;
        }
    });

    QUnit.test('empty selection rejects before confirmation and POST', function(assert) {
        contexts = [];
        expectRejection(assert, run(), function() {
            assert.strictEqual(state.confirmAccept, null);
            assert.strictEqual(state.requests.length, 0);
            assert.strictEqual(clearCount, 0);
        });
    });

    QUnit.test('cancellation preserves selection and avoids POST', function(assert) {
        const promise = run();
        state.confirmCancel();
        expectRejection(assert, promise, function() {
            assert.strictEqual(state.requests.length, 0);
            assert.strictEqual(clearCount, 0);
            assert.strictEqual(state.taskEvents.length, 0);
        });
    });

    QUnit.test('POST failure preserves selection', function(assert) {
        const promise = run();
        state.requestPromise = {then: function(resolve, reject) { reject(new Error('POST failed')); }};
        state.confirmAccept();
        expectRejection(assert, promise, function() {
            assert.strictEqual(clearCount, 0);
            assert.strictEqual(state.taskEvents.length, 0);
            assert.ok(state.errors.length);
        });
    });

    [null, {success: false, errorMessage: 'Denied'}, {success: true, data: {task: {}}}].forEach(function(response, index) {
        QUnit.test('invalid task response '+index+' preserves selection', function(assert) {
            const promise = run(response);
            state.confirmAccept();
            expectRejection(assert, promise, function() {
                assert.strictEqual(clearCount, 0);
                assert.strictEqual(state.taskEvents.length, 0);
            });
        });
    });

    QUnit.test('accepted mixed selection queues task and refreshes only matching completion', function(assert) {
        const done = assert.async();
        const response = {success: true, data: {task: {id: 'task-1', status: 'Queued'}}};
        const promise = run(response);
        assert.strictEqual(clearCount, 0, 'pending confirmation preserves selection');
        state.confirmAccept();
        assert.strictEqual(clearCount, 0, 'pending request preserves selection');
        promise.then(function(result) {
            assert.strictEqual(result, response);
            assert.strictEqual(state.requests.length, 1);
            assert.strictEqual(state.requests[0].method, 'POST');
            assert.deepEqual(state.requests[0].data.ids, [
                {id: 'item-1', signature: 'one', classUri: undefined},
                {id: 'class-1', signature: 'two', classUri: 'http://example.com/class'}
            ]);
            assert.strictEqual(clearCount, 1);
            assert.strictEqual(state.taskEvents[0].name, 'taskcreated');
            assert.strictEqual(state.taskEvents[0].data.task.status, 'created');
            assert.strictEqual(response.data.task.status, 'Queued', 'response remains unchanged');
            state.listeners.multitaskstatuschange({id: 'other', status: 'completed'});
            assert.strictEqual(refreshCount, 0);
            state.listeners.multitaskstatuschange({id: 'task-1', status: 'completed'});
            assert.strictEqual(refreshCount, 1);
            assert.strictEqual(state.listeners.multitaskstatuschange, undefined);
            done();
        }).catch(function(error) { assert.ok(false, error.message); done(); });
    });
});
