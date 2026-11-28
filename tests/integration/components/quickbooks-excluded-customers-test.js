import { module, test } from 'qunit';
import { setupRenderingTest } from 'dummy/tests/helpers';
import { click, fillIn, render } from '@ember/test-helpers';
import { hbs } from 'ember-cli-htmlbars';
import Service from '@ember/service';

class NotificationsStubService extends Service {
    messages = [];

    success(message) {
        this.messages.push(['success', message]);
    }

    serverError(error) {
        this.messages.push(['error', error?.message ?? String(error)]);
    }
}

class CurrentUserStubService extends Service {
    companyId = 'company-uuid';
}

const ADA = { uuid: 'cust-a', name: 'Ada Freight', email: 'ap@ada.test', excluded: false };
const BEA = { uuid: 'cust-b', name: 'Bea Logistics', email: '', excluded: true };

class FetchStubService extends Service {
    canEdit = true;
    fail = false;
    gets = [];
    posts = [];
    kept = [BEA];

    async get(path, query) {
        this.gets.push([path, query]);
        if (this.fail) {
            throw new Error('offline');
        }
        const text = query.query.toLowerCase();
        const all = [ADA, BEA].map((customer) => ({ ...customer, excluded: this.kept.some((kept) => kept.uuid === customer.uuid) }));
        const customers = text === '' ? all.filter((customer) => customer.excluded) : all.filter((customer) => customer.name.toLowerCase().includes(text));

        const result = { customers, can_edit: this.canEdit };

        return result;
    }

    async post(path, body) {
        this.posts.push([path, body]);
        this.kept = body.excluded ? [...this.kept, ADA] : this.kept.filter((customer) => customer.uuid !== body.customer);

        const result = { customer: { uuid: body.customer, excluded: body.excluded } };

        return result;
    }
}

module('Integration | Component | quickbooks-excluded-customers', function (hooks) {
    setupRenderingTest(hooks);

    hooks.beforeEach(function () {
        this.owner.register('service:notifications', NotificationsStubService);
        this.owner.register('service:fetch', FetchStubService);
        this.owner.register('service:current-user', CurrentUserStubService);
        this.fetch = this.owner.lookup('service:fetch');
        this.notifications = this.owner.lookup('service:notifications');
    });

    test('it lists the customers kept out of QuickBooks for the signed-in organization', async function (assert) {
        await render(hbs`<QuickbooksExcludedCustomers />`);

        assert.deepEqual(this.fetch.gets[0], ['customers', { company_uuid: 'company-uuid', query: '' }]);
        assert.dom('[data-test-excluded-customer]').exists({ count: 1 });
        assert.dom('[data-test-excluded-customer="cust-b"]').includesText('Bea Logistics');
        assert.dom('[data-test-excluded-customer="cust-b"] [data-test-excluded-badge]').hasText('Kept out of QuickBooks');
        assert.dom('[data-test-excluded-customer="cust-b"] [data-test-excluded-toggle]').hasText('Sync with QuickBooks');
    });

    test('it says so when no customer is kept out', async function (assert) {
        this.fetch.kept = [];
        await render(hbs`<QuickbooksExcludedCustomers />`);

        assert.dom('[data-test-excluded-empty]').hasText('No customers are kept out of QuickBooks.');
        assert.dom('[data-test-excluded-list]').doesNotExist();
    });

    test('a search finds a customer to keep out, and the switch keeps it out', async function (assert) {
        await render(hbs`<QuickbooksExcludedCustomers />`);

        await fillIn('[data-test-excluded-search]', 'ada');
        assert.deepEqual(this.fetch.gets.at(-1), ['customers', { company_uuid: 'company-uuid', query: 'ada' }]);
        assert.dom('[data-test-excluded-customer="cust-a"]').includesText('ap@ada.test');
        assert.dom('[data-test-excluded-customer="cust-a"] [data-test-excluded-badge]').doesNotExist();

        await click('[data-test-excluded-customer="cust-a"] [data-test-excluded-toggle]');

        assert.deepEqual(this.fetch.posts, [['customers', { company_uuid: 'company-uuid', customer: 'cust-a', excluded: true }]]);
        assert.dom('[data-test-excluded-customer="cust-a"] [data-test-excluded-badge]').exists();
        assert.deepEqual(this.notifications.messages, [['success', 'Ada Freight is now kept out of QuickBooks.']]);
    });

    test('letting a customer sync again removes it from the list', async function (assert) {
        await render(hbs`<QuickbooksExcludedCustomers />`);

        await click('[data-test-excluded-customer="cust-b"] [data-test-excluded-toggle]');

        assert.deepEqual(this.fetch.posts, [['customers', { company_uuid: 'company-uuid', customer: 'cust-b', excluded: false }]]);
        assert.dom('[data-test-excluded-empty]').exists();
        assert.deepEqual(this.notifications.messages, [['success', 'Bea Logistics will sync with QuickBooks again.']]);
    });

    test('a search with no match says so', async (assert) => {
        await render(hbs`<QuickbooksExcludedCustomers />`);

        await fillIn('[data-test-excluded-search]', 'zzz');

        assert.dom('[data-test-excluded-empty]').hasText('No customers match this search.');
    });

    test('a user who may only view the list gets no switch', async function (assert) {
        this.fetch.canEdit = false;
        await render(hbs`<QuickbooksExcludedCustomers />`);

        assert.dom('[data-test-excluded-customer]').exists({ count: 1 });
        assert.dom('[data-test-excluded-toggle]').doesNotExist();
    });

    test('a failed load is reported and shows no customers', async function (assert) {
        this.fetch.fail = true;
        await render(hbs`<QuickbooksExcludedCustomers />`);

        assert.dom('[data-test-excluded-unavailable]').hasText('Customers kept out of QuickBooks could not be loaded.');
        assert.dom('[data-test-excluded-customer]').doesNotExist();
    });
});
