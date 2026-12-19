import { strict as assert } from 'node:assert';
import { test } from 'node:test';
import { createUnsavedNavigationGuard } from '../../resources/js/lib/unsaved-navigation.ts';

void test('leaving an unfinished form waits for the in-app review', () => {
    const visit = { url: new URL('http://localhost/customers'), method: 'get' };
    let pending;
    const guard = createUnsavedNavigationGuard(
        () => false,
        (request) => {
            pending = request;
        },
        () => assert.fail('Navigation must wait for confirmation'),
    );

    assert.equal(guard.before(visit), false);
    assert.equal(pending, visit);
});

void test('confirming leave resumes the original visit once and protects subsequent edits', () => {
    const visit = {
        url: new URL('http://localhost/customers'),
        method: 'get',
        data: { search: 'Alice' },
        preserveScroll: true,
        onSuccess: () => {},
    };
    let reviews = 0;
    let navigations = 0;
    const guard = createUnsavedNavigationGuard(
        () => false,
        () => {
            reviews++;
        },
        (url, request) => {
            navigations++;
            assert.equal(url, visit.url);
            assert.equal(request, visit);
            assert.equal(guard.before(request), true);
        },
    );

    assert.equal(guard.before(visit), false);
    guard.leave(visit);
    assert.equal(navigations, 1);
    assert.equal(reviews, 1);
    assert.equal(guard.before(visit), false);
    assert.equal(reviews, 2);
});

void test('keeping editing leaves the next navigation protected', () => {
    const visit = { url: new URL('http://localhost/reports') };
    let reviews = 0;
    const guard = createUnsavedNavigationGuard(
        () => false,
        () => {
            reviews++;
        },
        () => assert.fail('Keeping editing must not navigate'),
    );

    assert.equal(guard.before(visit), false);
    assert.equal(guard.before(visit), false);
    assert.equal(reviews, 2);
});

void test('saving the form proceeds without a leave warning', () => {
    const guard = createUnsavedNavigationGuard(
        () => true,
        () => assert.fail('Saving must not show the leave warning'),
        () => assert.fail('The original submission handles navigation'),
    );

    assert.equal(guard.before({ method: 'post' }), true);
});

void test('a failed navigation does not leave the guard bypassed', () => {
    const visit = { url: new URL('http://localhost/dashboard') };
    const guard = createUnsavedNavigationGuard(
        () => false,
        () => {},
        () => {
            throw new Error('Navigation failed');
        },
    );

    assert.throws(() => guard.leave(visit), /Navigation failed/);
    assert.equal(guard.before(visit), false);
});
