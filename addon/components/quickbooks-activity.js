import Component from '@glimmer/component';
import { tracked } from '@glimmer/tracking';
import { guidFor } from '@ember/object/internals';
import { action } from '@ember/object';
import { inject as service } from '@ember/service';
import { later } from '@ember/runloop';
import { activityRows } from '../utils/activity-view';

const NAMESPACE = 'quickbooks/int/v1';
const PAGE_SIZE = 25;

function withPageBounds(meta, fallbackPage) {
    if (!meta) {
        return null;
    }

    const perPage = Number(meta.per_page) || PAGE_SIZE;
    const current = Number(meta.current_page) || fallbackPage || 1;
    const total = Number(meta.total) || 0;
    let from = total === 0 ? 0 : (current - 1) * perPage + 1;
    let to = total === 0 ? 0 : Math.min(current * perPage, total);

    if (meta.from !== null && meta.from !== undefined) {
        from = Number(meta.from);
    }

    if (meta.to !== null && meta.to !== undefined) {
        to = Number(meta.to);
    }

    return {
        ...meta,
        from,
        to,
    };
}

export default class QuickbooksActivityComponent extends Component {
    @service fetch;
    @service currentUser;
    @service notifications;
    @service intl;

    @tracked loadedBatches = null;
    @tracked loadedMeta = null;
    @tracked page = 1;
    @tracked activityLoadFailed = false;
    @tracked pagerVersion = 0;

    requestId = 0;
    loadFailedId = `${guidFor(this)}-load-failed`;

    constructor() {
        super(...arguments);

        if (this.args.batches === undefined) {
            this.load(1);
        }
    }

    get rows() {
        const batches = this.args.batches !== undefined ? this.args.batches : this.loadedBatches || [];

        return activityRows(batches).map((row) => ({
            ...row,
            when: row.when instanceof Date ? this.intl.formatDate(row.when, { dateStyle: 'medium', timeStyle: 'short' }) : row.when,
            trigger: this.translated('quickbooks.activity.trigger', row.trigger),
            directionLabel: this.translated('quickbooks.activity.direction', row.direction),
            status: this.statusLabel(row.status),
            resultsText: this.resultsText(row.results),
            error: this.displayError(row.error),
        }));
    }

    resultsText(results) {
        if (!results.length) {
            return this.intl.t('quickbooks.activity.results.none');
        }

        return results.map((result) => this.intl.t(`quickbooks.activity.results.${result.name}`, { count: result.count })).join(', ');
    }

    translated(prefix, value) {
        if (!value) {
            return '';
        }

        const key = `${prefix}.${value}`;

        return this.intl.exists(key) ? this.intl.t(key) : value;
    }

    statusLabel(status) {
        if (!status) {
            return '';
        }

        const key = `quickbooks.activity.status.${status}`;
        if (this.intl.exists(key)) {
            return this.intl.t(key);
        }

        return status.charAt(0).toUpperCase() + status.slice(1);
    }

    displayError(error) {
        if (typeof error !== 'string' || error === '') {
            return error || null;
        }

        const page = this.intl.t('quickbooks.connection.title');
        const credentials = this.intl.t('quickbooks.activity.credentials-where');

        // Stored errors can name the page by an older title. Only an installation administrator can check credentials, in Admin settings.
        return error
            .split('Check Client ID and Client secret on Connection.')
            .join(credentials)
            .split('Check Client ID and Client secret on Quickbooks Setup.')
            .join(credentials)
            .split('Connection Config')
            .join(page)
            .split('Quickbooks Setup')
            .join(page)
            .split('from Connection')
            .join(`from ${page}`)
            .split('on Connection')
            .join(`on ${page}`);
    }

    get meta() {
        return this.args.batches !== undefined ? (this.args.meta ?? null) : this.loadedMeta;
    }

    get currentPage() {
        if (this.args.batches !== undefined) {
            return Number(this.args.meta?.current_page) || 1;
        }

        return this.page;
    }

    get paginationMeta() {
        return withPageBounds(this.meta, this.currentPage);
    }

    // Pagination keeps its own page from when it was created, so it is rebuilt after a failed page change.
    get pagerKeys() {
        return [this.pagerVersion];
    }

    get showPagination() {
        return Number(this.meta?.last_page) > 1;
    }

    get loadFailed() {
        return this.args.batches === undefined && this.activityLoadFailed;
    }

    get showEmptyState() {
        if (this.rows.length || this.loadFailed) {
            return false;
        }

        if (this.args.batches !== undefined) {
            return true;
        }

        return this.loadedBatches !== null;
    }

    get isLoading() {
        return this.args.batches === undefined && this.loadedBatches === null && !this.activityLoadFailed;
    }

    @action
    changePage(page) {
        if (this.args.batches !== undefined) {
            this.args.onPageChange?.(page);
            return;
        }

        this.load(page);
    }

    async load(page = 1) {
        const requested = Math.max(1, Number(page) || 1);
        const requestId = ++this.requestId;

        try {
            const result = await this.fetch.get(
                'batches',
                {
                    company_uuid: this.currentUser.companyId,
                    page: requested,
                    per_page: PAGE_SIZE,
                },
                { namespace: NAMESPACE }
            );

            if (requestId !== this.requestId) {
                return;
            }

            this.loadedBatches = result?.batches ?? [];
            this.loadedMeta = result?.meta ?? null;
            this.page = Number(result?.meta?.current_page) || requested;
            this.activityLoadFailed = false;
        } catch (error) {
            if (requestId !== this.requestId) {
                return;
            }

            // Keep the page already on screen so the pager can retry. Only an initial failure has nothing to keep.
            const pageChange = this.loadedBatches !== null;
            if (pageChange === false) {
                this.loadedMeta = null;
            }
            this.activityLoadFailed = true;
            this.pagerVersion++;
            this.notifications.serverError(error);

            // Rebuilding the pager removes the button that had focus, so focus moves to the error instead.
            if (pageChange === true) {
                // Runs after the render. Focusing a node that is gone does nothing, so teardown needs no cancel.
                // eslint-disable-next-line ember/no-runloop -- ember-lifeline is not in the 0.9 console, so a runtime engine cannot import it
                later(this, this.focusLoadFailed, 0);
            }
        }
    }

    focusLoadFailed() {
        document.getElementById(this.loadFailedId)?.focus();
    }
}
