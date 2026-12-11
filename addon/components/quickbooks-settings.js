import Component from '@glimmer/component';
import { action } from '@ember/object';
import { tracked } from '@glimmer/tracking';
import { inject as service } from '@ember/service';
import { schedule } from '@ember/runloop';
import { DEFAULT_ENVIRONMENT, fieldState, normalizeSyncDirection, secretPresentation, validateSettings, webhookVerifierPresentation } from '../utils/settings-form';

// The sync options sit in three panels, in this order: when syncs start, how much waiting work starts one, and
// what happens after a change could not be sent.
const SYNC_GROUPS = [
    { key: 'schedule', titleKey: 'quickbooks.settings.schedule', fields: ['interval_minutes', 'periodic_interval_hours'] },
    { key: 'queue', titleKey: 'quickbooks.settings.queue', fields: ['queue_threshold'] },
    { key: 'retries', titleKey: 'quickbooks.settings.retries', fields: ['retry_limit', 'default_backoff_seconds'] },
];
const SYNC_FIELDS = SYNC_GROUPS.flatMap((group) => group.fields);
const NUMBER_FIELDS = SYNC_FIELDS;
const MINIMUMS = {
    interval_minutes: 1,
    periodic_interval_hours: 1,
    queue_threshold: 1,
    retry_limit: 1,
    default_backoff_seconds: 5,
};
const AUTH_FIELDS = ['environment', 'client_id'];
const POLICY_FIELDS = [
    'customer_conflict',
    'customer_reference',
    'customer_direction',
    'invoice_conflict',
    'invoice_reference',
    'invoice_direction',
    'payment_conflict',
    'payment_reference',
    'payment_direction',
    'wallet_conflict',
    'wallet_reference',
    'wallet_direction',
    'tax_source',
];
const PRIMARY_ENTITIES = ['customer', 'invoice', 'payment', 'wallet'];
// Every sync setting an organization can change, in screen order. Each can differ from the admin default.
const COMPARED_FIELDS = [...SYNC_FIELDS, ...PRIMARY_ENTITIES.flatMap((entity) => [`${entity}_enabled`, `${entity}_conflict`, `${entity}_direction`]), 'tax_source'];
const CHOICE_DEFAULTS = {
    customer_conflict: 'quickbooks',
    customer_reference: 'quickbooks',
    invoice_conflict: 'quickbooks',
    invoice_reference: 'quickbooks',
    payment_conflict: 'quickbooks',
    payment_reference: 'quickbooks',
    wallet_conflict: 'quickbooks',
    wallet_reference: 'quickbooks',
    customer_direction: 'both',
    invoice_direction: 'both',
    payment_direction: 'both',
    wallet_direction: 'both',
    tax_source: 'quickbooks',
};
const ERROR_FIELD_ORDER = [
    'environment',
    'client_id',
    'client_secret',
    'webhook_verifier',
    'interval_minutes',
    'periodic_interval_hours',
    'queue_threshold',
    'retry_limit',
    'default_backoff_seconds',
    'customer_conflict',
    'customer_reference',
    'customer_direction',
    'invoice_conflict',
    'invoice_reference',
    'invoice_direction',
    'payment_conflict',
    'payment_reference',
    'payment_direction',
    'wallet_conflict',
    'wallet_reference',
    'wallet_direction',
    'tax_source',
];

const CREDENTIAL_FIELDS = ['environment', 'client_id', 'client_secret', 'webhook_verifier'];

function firstErrorKey(errors) {
    return ERROR_FIELD_ORDER.find((key) => errors?.[key]) || Object.keys(errors || {})[0] || null;
}

function errorFieldSelector(key) {
    if (typeof key === 'string' && key.endsWith('_reference')) {
        return `[data-test-sync="${key.replace(/_reference$/, '_conflict')}"]`;
    }

    if (CREDENTIAL_FIELDS.includes(key)) {
        return `[data-test-field="${key}"]`;
    }

    return `[data-test-sync="${key}"]`;
}

// The server computes both addresses: the webhook receiver from the API address (APP_URL), the OAuth redirect from
// the console's QuickBooks page (CONSOLE_HOST). Each is shown once, as text inside the guidance step that says where
// it goes in Intuit, and is never edited here. Every one that is not a public https address is listed in one warning at
// the top of Authentication, outside the collapsed steps.
const DISPLAY_URLS = {
    redirect: {
        key: 'public_oauth_redirect_url',
        readyKey: 'public_oauth_redirect_ready',
        notPublicTitleKey: 'quickbooks.settings.urls.not-public-oauth-title',
        notPublicKey: 'quickbooks.settings.urls.not-public-oauth',
    },
    webhook: {
        key: 'public_webhook_receiver_url',
        readyKey: 'public_webhook_receiver_ready',
        notPublicTitleKey: 'quickbooks.settings.urls.not-public-webhook-title',
        notPublicKey: 'quickbooks.settings.urls.not-public-webhook',
    },
};

// The screen has one Primary. A blank one is the default, QuickBooks. Any other value than quickbooks is Fleetbase,
// including a stored conflict of report.
function displayedPrimary(conflict) {
    if (isBlank(conflict)) {
        return CHOICE_DEFAULTS.customer_conflict;
    }

    return conflict === 'quickbooks' ? 'quickbooks' : 'fleetbase';
}

function isBlank(value) {
    return value === '' || value === null || value === undefined;
}

// A missing enabled flag is on; only an explicit false (in any stored form) is off.
function isOn(stored) {
    return !(stored === false || stored === 'false' || stored === 0 || stored === '0');
}

function primaryEntity(key) {
    return PRIMARY_ENTITIES.find((entity) => key === `${entity}_conflict` || key === `${entity}_reference`) ?? null;
}

const LABEL_KEYS = {
    client_id: 'quickbooks.settings.fields.client-id',
    environment: 'quickbooks.settings.fields.environment',
    interval_minutes: 'quickbooks.settings.fields.interval-minutes',
    periodic_interval_hours: 'quickbooks.settings.fields.periodic-interval-hours',
    queue_threshold: 'quickbooks.settings.fields.queue-threshold',
    retry_limit: 'quickbooks.settings.fields.retry-limit',
    default_backoff_seconds: 'quickbooks.settings.fields.retry-delay',
};

const HINT_KEYS = {
    client_id: 'quickbooks.settings.hints.client-id',
    environment: 'quickbooks.settings.hints.environment',
    interval_minutes: 'quickbooks.settings.hints.interval-minutes',
    periodic_interval_hours: 'quickbooks.settings.hints.periodic-interval-hours',
    queue_threshold: 'quickbooks.settings.hints.queue-threshold',
    retry_limit: 'quickbooks.settings.hints.retry-limit',
    default_backoff_seconds: 'quickbooks.settings.hints.retry-delay',
};

export default class QuickbooksSettingsComponent extends Component {
    @service notifications;
    @service intl;
    @service modalsManager;

    @tracked draft = {};
    @tracked errors = {};
    @tracked saving = false;
    // A typed secret shows in plain text until it is saved or hidden with the eye button.
    @tracked visibleSecrets = {};

    secretVisible(key) {
        return this.visibleSecrets[key] ?? true;
    }

    // The organization screen edits sync options only: no credentials, no URLs.
    get syncOnly() {
        return this.args.syncOnly === true;
    }

    get syncSource() {
        return this.args.sync;
    }

    // The note only describes a finished, successful load.
    get showCopyNote() {
        return this.syncOnly && this.args.settingsLoaded === true && this.args.settingsLoadFailed !== true;
    }

    get hasCopy() {
        return this.args.hasCopy === true;
    }

    // Marks only on the organization screen, once it has the admin defaults to compare with.
    // Each entry is keyed by field: { key, label, fieldLabel }, where label is the admin's value in words.
    get differences() {
        const differences = {};
        const defaults = this.args.defaults;
        if (this.syncOnly && defaults && this.args.settingsLoaded === true && this.args.settingsLoadFailed !== true) {
            COMPARED_FIELDS.filter((key) => Object.hasOwn(defaults, key) && this.shownValue(key) !== this.adminValue(key)).forEach((key) => {
                differences[key] = { key, label: this.adminLabel(key), fieldLabel: this.fieldLabel(key) };
            });
        }

        return differences;
    }

    get differenceCount() {
        return Object.keys(this.differences).length;
    }

    // The value the form shows for a key, as a string that can be compared with the admin's.
    shownValue(key) {
        if (key.endsWith('_enabled')) {
            return String(this.entityEnabled(key.slice(0, -'_enabled'.length)));
        }
        if (key.endsWith('_direction')) {
            return this.entityDirection(key.slice(0, -'_direction'.length)).direction;
        }

        return String(this.present(key).value);
    }

    adminValue(key) {
        const stored = this.args.defaults[key];
        if (key.endsWith('_enabled')) {
            return String(isOn(stored));
        }
        if (key.endsWith('_direction')) {
            return normalizeSyncDirection(stored);
        }
        const state = { value: stored };
        this.applyPresentDefault(state, key);

        return key.endsWith('_conflict') ? displayedPrimary(state.value) : String(state.value);
    }

    adminLabel(key) {
        const value = this.adminValue(key);
        if (key.endsWith('_enabled')) {
            return this.intl.t(value === 'true' ? 'quickbooks.settings.differs.on' : 'quickbooks.settings.differs.off');
        }

        return NUMBER_FIELDS.includes(key) ? value : this.intl.t(`quickbooks.settings.options.${value}`);
    }

    fieldLabel(key) {
        const entity = PRIMARY_ENTITIES.find((name) => key.startsWith(`${name}_`));
        const entityLabel = entity ? this.intl.t(`quickbooks.settings.entities.${entity}`) : null;
        if (key.endsWith('_enabled')) {
            return entityLabel;
        }
        if (key.endsWith('_conflict')) {
            return this.intl.t('quickbooks.settings.entity-primary', { entity: entityLabel });
        }
        if (key.endsWith('_direction')) {
            return this.intl.t('quickbooks.settings.entity-sync-direction', { entity: entityLabel });
        }

        return this.intl.t(key === 'tax_source' ? 'quickbooks.settings.tax-source' : LABEL_KEYS[key]);
    }

    // Puts the admin's value for one field into the form. Nothing is saved until Save Changes, like any other edit.
    @action
    useAdminValue(key) {
        const value = this.adminValue(key);
        if (key.endsWith('_enabled')) {
            this.setEntityEnabled(key.slice(0, -'_enabled'.length), value === 'true');
        } else {
            // A Primary is edited under its entity name, which sets its conflict and reference together.
            this.update(key.endsWith('_conflict') ? key.slice(0, -'_conflict'.length) : key, { target: { value } });
        }
    }

    // Only a person who can edit can reset a field.
    get onUseAdminValue() {
        return this.readOnly ? null : this.useAdminValue;
    }

    // Reset is for an organization that can edit its own copy of the sync settings.
    get showReset() {
        return this.syncOnly && !this.readOnly;
    }

    get resetDisabled() {
        return this.args.settingsLoadFailed === true || this.args.settingsLoaded !== true || this.saving || this.args.busy === true || this.readOnly;
    }

    @action
    reset() {
        if (this.resetDisabled) {
            return;
        }

        this.modalsManager.confirm({
            title: this.intl.t('quickbooks.settings.reset-confirm-title'),
            body: this.intl.t('quickbooks.settings.reset-confirm'),
            acceptButtonText: this.intl.t('quickbooks.settings.reset'),
            confirm: () => this.performReset(),
        });
    }

    async performReset() {
        this.saving = true;
        try {
            await this.args.onReset?.();
            this.notifications.success(this.intl.t('quickbooks.settings.reset-done'));
            this.primaryTouched.clear();
            this.draft = {};
            this.errors = {};
        } catch (error) {
            this.showServerError(error);
        } finally {
            this.saving = false;
        }
    }

    // Saves and resets reject with the server's JSON body (rawError), or with an Error when the request itself failed.
    showServerError(error) {
        if (error instanceof Error) {
            this.notifications.serverError(error);
            return;
        }

        const message = (typeof error?.message === 'string' && error.message) || (Array.isArray(error?.errors) && error.errors[0]);
        this.notifications.error(message || this.intl.t('quickbooks.messages.settings-invalid'));
    }

    // A server error for a key no field renders (such as settings) would otherwise be silent.
    showFieldlessError(error, serverErrors) {
        const rendered = Object.keys(serverErrors).some((key) => ERROR_FIELD_ORDER.includes(key) || key.endsWith('_enabled'));
        if (rendered) {
            return;
        }

        const message = typeof error?.message === 'string' && error.message;
        this.notifications.error(message || this.intl.t('quickbooks.messages.settings-invalid'));
    }

    // Saving is for installation administrators, so the server's can_edit is the only answer.
    // A missing value (a host that does not pass it) leaves the form editable and the server decides.
    get readOnly() {
        return this.args.canEdit === false;
    }

    // The note only describes a finished, successful load. Loading or a failed load must not claim the caller lacks permission.
    get showReadOnlyNote() {
        return this.args.settingsLoaded === true && this.readOnly;
    }

    get saveDisabled() {
        return this.args.settingsLoadFailed === true || this.saving || this.readOnly;
    }

    primaryTouched = new Set();

    get authFields() {
        return AUTH_FIELDS.map((key) => this.present(key));
    }

    get syncGroups() {
        return SYNC_GROUPS.map((group) => ({
            key: group.key,
            title: this.intl.t(group.titleKey),
            fields: group.fields.map((key) => this.present(key)),
        }));
    }

    get policies() {
        return [
            { entity: 'customer', label: this.intl.t('quickbooks.settings.entities.customer') },
            { entity: 'invoice', label: this.intl.t('quickbooks.settings.entities.invoice') },
            { entity: 'payment', label: this.intl.t('quickbooks.settings.entities.payment') },
            { entity: 'wallet', label: this.intl.t('quickbooks.settings.entities.wallet') },
        ].map((policy) => {
            const conflict = this.present(`${policy.entity}_conflict`);
            const reference = this.present(`${policy.entity}_reference`);
            const direction = this.entityDirection(policy.entity);

            return {
                ...policy,
                enabled: this.entityEnabled(policy.entity),
                enabledKey: `${policy.entity}_enabled`,
                primary: displayedPrimary(conflict.value),
                conflictKey: conflict.key,
                referenceKey: reference.key,
                direction: direction.direction,
                directionKey: direction.directionKey,
            };
        });
    }

    get taxSource() {
        return this.present('tax_source').value;
    }

    get displayedUrls() {
        const urls = {
            redirect: this.displayedUrl(DISPLAY_URLS.redirect),
            webhook: this.displayedUrl(DISPLAY_URLS.webhook),
        };

        return urls;
    }

    displayedUrl(field) {
        const value = this.args.settings?.[field.key];
        const url = {
            key: field.key,
            value: typeof value === 'string' ? value : '',
        };

        return url;
    }

    // In step order: the redirect, then the webhook receiver.
    get urlWarnings() {
        return [DISPLAY_URLS.redirect, DISPLAY_URLS.webhook]
            .filter((field) => this.args.settings?.[field.readyKey] === false)
            .map((field) => ({ key: field.key, title: this.intl.t(field.notPublicTitleKey), text: this.intl.t(field.notPublicKey) }));
    }

    get secret() {
        const presentation = secretPresentation(this.args.settings);
        // A saved secret or verifier belongs to the saved Client ID, so neither is offered for a changed one.
        const savedClientId = String(this.args.settings?.client_id || '').trim();
        const clientId = String(this.present('client_id').value || '').trim();
        const clientChanged = Boolean(savedClientId && clientId && clientId !== savedClientId);
        if (clientChanged) {
            presentation.set = false;
        }
        if (this.draft.client_secret !== null && this.draft.client_secret !== undefined) {
            presentation.value = this.draft.client_secret;
        }
        // An empty field has nothing to show, so its button offers Show.
        presentation.visible = Boolean(presentation.value) && this.secretVisible('client_secret');
        // The fields template already receives this object, so the verifier rides along with the same blank-keeps-saved shape.
        presentation.verifier = webhookVerifierPresentation(this.args.settings);
        if (clientChanged) {
            presentation.verifier.set = false;
        }
        if (this.draft.webhook_verifier !== null && this.draft.webhook_verifier !== undefined) {
            presentation.verifier.value = this.draft.webhook_verifier;
        }
        presentation.verifier.visible = Boolean(presentation.verifier.value) && this.secretVisible('webhook_verifier');

        return presentation;
    }

    present(key) {
        const source = AUTH_FIELDS.includes(key) ? this.args.settings : this.syncSource;
        const state = fieldState(source, key);
        this.applyPresentDefault(state, key);
        this.applyPresentDraft(state, key);

        return this.presentField(key, state);
    }

    applyPresentDefault(state, key) {
        if (isBlank(state.value) === false) {
            return;
        }
        if (key === 'interval_minutes') {
            state.value = 5;
        } else if (key === 'periodic_interval_hours') {
            state.value = 24;
        } else if (key === 'queue_threshold') {
            state.value = 20;
        } else if (key === 'environment') {
            state.value = DEFAULT_ENVIRONMENT;
        } else if (CHOICE_DEFAULTS[key]) {
            state.value = CHOICE_DEFAULTS[key];
        }
    }

    applyPresentDraft(state, key) {
        const entity = primaryEntity(key);
        if (entity) {
            // Dropdown edits live in the draft. Otherwise show the loaded Primary.
            const drafted = this.primaryTouched.has(entity) && Object.hasOwn(this.draft, key);
            state.value = drafted ? this.draft[key] : displayedPrimary(this.syncSource?.[`${entity}_conflict`]);

            return;
        }
        if (Object.hasOwn(this.draft, key)) {
            state.value = this.draft[key];
        }
    }

    presentField(key, state) {
        return {
            key,
            label: LABEL_KEYS[key] ? this.intl.t(LABEL_KEYS[key]) : key,
            hint: HINT_KEYS[key] ? this.intl.t(HINT_KEYS[key]) : null,
            type: NUMBER_FIELDS.includes(key) ? 'number' : 'text',
            min: MINIMUMS[key] ?? null,
            ...state,
        };
    }

    @action
    toggleVisibility(key) {
        this.visibleSecrets = { ...this.visibleSecrets, [key]: !this.secretVisible(key) };
    }

    @action
    update(key, event) {
        const value = event.target.value;
        if (PRIMARY_ENTITIES.includes(key)) {
            const conflictKey = `${key}_conflict`;
            const referenceKey = `${key}_reference`;
            this.primaryTouched.add(key);
            this.draft = {
                ...this.draft,
                [conflictKey]: value,
                [referenceKey]: value,
            };
            if (this.errors[conflictKey] || this.errors[referenceKey]) {
                const errors = { ...this.errors };
                delete errors[conflictKey];
                delete errors[referenceKey];
                this.errors = errors;
            }
            return;
        }

        this.draft = { ...this.draft, [key]: value };
        if (this.errors[key]) {
            const errors = { ...this.errors };
            delete errors[key];
            this.errors = errors;
        }
    }

    @action
    setEntityEnabled(entity, enabled) {
        enabled = enabled === true;
        this.draft = { ...this.draft, [`${entity}_enabled`]: enabled };
        if (!enabled) {
            const errors = { ...this.errors };
            delete errors[`${entity}_conflict`];
            delete errors[`${entity}_reference`];
            delete errors[`${entity}_direction`];
            this.errors = errors;
        }
    }

    // The host Toggle is a focusable span that only reacts to clicks, so Space and Enter click it.
    @action
    toggleKey(event) {
        if (this.readOnly || (event.key !== ' ' && event.key !== 'Enter')) {
            return;
        }

        event.preventDefault();
        event.currentTarget.click();
    }

    revealFirstError(errors) {
        const key = firstErrorKey(errors);
        // The render queue is already holding Glimmer's revalidate job, so this
        // runs after the DOM updates.
        // eslint-disable-next-line ember/no-runloop -- ember-lifeline is not in the 0.9 console, so a runtime engine cannot import it
        schedule('render', () => {
            const root = document.querySelector('[data-test-settings-scope]');
            if (!root || !key) {
                return;
            }

            const field = root.querySelector(errorFieldSelector(key));
            const target = field || root.querySelector(`[data-test-error="${CSS.escape(key)}"]`);
            if (!target) {
                return;
            }

            target.scrollIntoView?.({ block: 'center' });
            target.focus?.();
        });
    }

    @action
    async save(event) {
        event?.preventDefault?.();
        if (this.saveDisabled || this.args.settingsLoaded === false) {
            return;
        }

        const auth = this.syncOnly ? null : this.buildAuth();
        const sync = this.buildSync();
        const errors = validateSettings({
            auth: auth && { ...auth, client_secret: this.draft.client_secret || '', webhook_verifier: this.draft.webhook_verifier || '' },
            sync,
            secretSet: Boolean(this.args.settings?.client_secret_set),
            verifierSet: Boolean(this.args.settings?.webhook_verifier_set),
            savedClientId: this.args.settings?.client_id ?? '',
            syncOnly: this.syncOnly,
        });
        this.errors = this.localizeErrors(errors);
        if (Object.keys(errors).length) {
            this.revealFirstError(errors);
            return;
        }

        const turnedOn = this.turnedOnEntities();
        if (turnedOn.length) {
            this.confirmTurnOn(turnedOn, auth, sync);
            return;
        }

        await this.performSave(auth, sync);
    }

    buildSync() {
        const sync = {};
        SYNC_FIELDS.forEach((key) => {
            sync[key] = this.numeric(key);
        });
        POLICY_FIELDS.forEach((key) => {
            if (key.endsWith('_direction')) {
                const entity = key.slice(0, -'_direction'.length);
                sync[key] = this.entityDirection(entity).direction;
                return;
            }
            sync[key] = this.present(key).value;
        });
        PRIMARY_ENTITIES.forEach((entity) => {
            sync[`${entity}_enabled`] = this.entityEnabled(entity);
        });

        return sync;
    }

    // Only an organization save queues records: one turned on sends every existing record of that type.
    // The global settings are a template and queue nothing, so they never ask.
    turnedOnEntities() {
        if (!this.syncOnly) {
            return [];
        }

        return PRIMARY_ENTITIES.filter((entity) => !isOn(this.syncSource?.[`${entity}_enabled`]) && this.entityEnabled(entity));
    }

    confirmTurnOn(entities, auth, sync) {
        const labels = entities.map((entity) => this.intl.t(`quickbooks.settings.entities.${entity}`)).join(', ');

        this.modalsManager.confirm({
            title: this.intl.t('quickbooks.settings.turn-on-confirm-title'),
            body: this.intl.t('quickbooks.settings.turn-on-confirm', { entities: labels }),
            acceptButtonText: this.intl.t('quickbooks.settings.save'),
            confirm: () => this.performSave(auth, sync),
        });
    }

    async performSave(auth, sync) {
        this.saving = true;
        try {
            if (this.syncOnly) {
                await this.args.onSave?.({ scope: 'company', sync });
            } else {
                await this.args.onSave?.({ scope: 'company', auth, sync });
            }
            this.notifications.success(this.intl.t('quickbooks.settings.saved'));
            this.primaryTouched.clear();
            this.draft = {};
            this.visibleSecrets = {};
            this.errors = {};
        } catch (error) {
            const serverErrors = error?.errors;
            if (serverErrors && typeof serverErrors === 'object' && !Array.isArray(serverErrors)) {
                this.errors = this.localizeErrors(serverErrors);
                this.revealFirstError(serverErrors);
                this.showFieldlessError(error, serverErrors);
            } else {
                this.showServerError(error);
            }
        } finally {
            this.saving = false;
        }
    }

    buildAuth() {
        const auth = {
            client_id: String(this.present('client_id').value || '').trim(),
            environment: this.present('environment').value || DEFAULT_ENVIRONMENT,
        };
        if (this.draft.client_secret) {
            auth.client_secret = this.draft.client_secret;
        }
        if (this.draft.webhook_verifier) {
            auth.webhook_verifier = this.draft.webhook_verifier;
        }

        return auth;
    }

    localizeErrors(errors) {
        const localized = {};
        Object.keys(errors || {}).forEach((key) => {
            const value = errors[key];
            localized[key] = typeof value === 'string' && value.startsWith('quickbooks.') ? this.intl.t(value) : value;
        });

        return localized;
    }

    entityEnabled(entity) {
        const key = `${entity}_enabled`;

        return isOn(Object.hasOwn(this.draft, key) ? this.draft[key] : this.syncSource?.[key]);
    }

    entityDirection(entity) {
        const directionKey = `${entity}_direction`;
        const stored = Object.hasOwn(this.draft, directionKey) ? this.draft[directionKey] : this.syncSource?.[directionKey];

        return {
            direction: normalizeSyncDirection(stored),
            directionKey,
        };
    }

    numeric(key) {
        const value = this.present(key).value;
        if (typeof value === 'string' && /^-?\d+$/.test(value.trim())) {
            return Number(value);
        }

        return value;
    }
}
