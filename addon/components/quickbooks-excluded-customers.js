import Component from '@glimmer/component';
import { tracked } from '@glimmer/tracking';
import { action } from '@ember/object';
import { cancel, debounce } from '@ember/runloop';
import { inject as service } from '@ember/service';

const NAMESPACE = 'quickbooks/int/v1';
const SEARCH_DELAY = 300;

// The customers an organization keeps out of QuickBooks: the list, a search for a customer to add, and the switch.
export default class QuickbooksExcludedCustomersComponent extends Component {
    @service fetch;
    @service currentUser;
    @service notifications;
    @service intl;

    @tracked customers = [];
    @tracked query = '';
    @tracked loading = true;
    @tracked loadFailed = false;
    @tracked canEdit = false;
    // The customer being switched, so a second click waits for the first.
    @tracked changing = null;

    // The latest request wins: an answer to an older search must not replace a newer one.
    latest = 0;

    constructor(owner, args) {
        super(owner, args);
        this.load();
    }

    willDestroy(...args) {
        super.willDestroy(...args);
        // eslint-disable-next-line ember/no-runloop -- ember-lifeline is not in the 0.9 console, so a runtime engine cannot import it
        cancel(this.searchTimer);
    }

    get searching() {
        return this.query.trim() !== '';
    }

    get isBusy() {
        return this.changing !== null;
    }

    get emptyKey() {
        return this.searching ? 'quickbooks.excluded.no-match' : 'quickbooks.excluded.empty';
    }

    async load() {
        const request = ++this.latest;
        this.loading = true;
        try {
            const result = await this.fetch.get('customers', { company_uuid: this.currentUser.companyId, query: this.query.trim() }, { namespace: NAMESPACE });
            if (request !== this.latest) {
                return;
            }
            this.customers = result?.customers ?? [];
            this.canEdit = result?.can_edit === true;
            this.loadFailed = false;
        } catch {
            if (request === this.latest) {
                this.customers = [];
                this.loadFailed = true;
            }
        } finally {
            if (request === this.latest) {
                this.loading = false;
            }
        }
    }

    @action
    search(event) {
        this.query = event.target.value;
        // eslint-disable-next-line ember/no-runloop -- ember-lifeline is not in the 0.9 console, so a runtime engine cannot import it
        this.searchTimer = debounce(this, this.load, SEARCH_DELAY);
    }

    @action
    async toggle(customer) {
        if (!this.canEdit || this.isBusy) {
            return;
        }

        const excluded = !customer.excluded;
        this.changing = customer.uuid;
        try {
            await this.fetch.post('customers', { company_uuid: this.currentUser.companyId, customer: customer.uuid, excluded }, { namespace: NAMESPACE });
            this.notifications.success(this.intl.t(excluded ? 'quickbooks.excluded.kept-out' : 'quickbooks.excluded.synced-again', { name: customer.name }));
            await this.load();
        } catch (error) {
            this.notifications.serverError(error);
        } finally {
            this.changing = null;
        }
    }
}
