/**
 * Multi select with all order and delivery statuses of the shop, including custom ones.
 *
 * bin/prepare copies this file into the administration sources of each plugin, and also ships it as is in the public
 * bundle. It must therefore run unbuilt in the browser: no imports, no exports.
 */
{
    const { Component, Mixin } = Shopware;
    const { Criteria } = Shopware.Data;

    const EVENT_PREFIX = 'state_enter.';

    Component.register('valued-order-status-select', {
        template: `
            <sw-multi-select
                :value="value"
                :options="statusOptions"
                :placeholder="placeholder"
                :disabled="disabled"
                :error="error"
                :is-loading="isLoading"
                @update:value="$emit('update:value', $event)"
            />
        `,

        inheritAttrs: false,

        inject: ['repositoryFactory'],

        emits: ['update:value'],

        mixins: [
            Mixin.getByName('notification'),
            Mixin.getByName('sw-inline-snippet'),
        ],

        props: {
            value: {
                type: Array,
                required: false,
                default: null,
            },
            // The state machines to list, as configured in config.xml: [{ id: technicalName, name: translations }]
            options: {
                type: Array,
                required: true,
            },
            placeholder: {
                type: String,
                required: false,
                default: '',
            },
            disabled: {
                type: Boolean,
                required: false,
                default: false,
            },
            error: {
                type: Object,
                required: false,
                default: null,
            },
        },

        data() {
            return {
                states: [],
                isLoading: true,
            };
        },

        computed: {
            stateOptions() {
                return this.options.flatMap((machine) => {
                    return this.states
                        .filter((state) => state.stateMachine.technicalName === machine.id)
                        .map((state) => ({
                            value: `${EVENT_PREFIX}${machine.id}.${state.technicalName}`,
                            label: `${this.getInlineSnippet(machine.name)}: ${state.translated.name}`,
                        }));
                });
            },

            // Keeps saved statuses visible, and removable, when they no longer exist or could not be loaded
            statusOptions() {
                if (this.isLoading) {
                    return [];
                }

                const known = this.stateOptions.map((option) => option.value);
                const unknown = (this.value ?? []).filter((value) => !known.includes(value));

                return [
                    ...this.stateOptions,
                    ...unknown.map((value) => ({ value, label: value.replace(EVENT_PREFIX, '') })),
                ];
            },
        },

        created() {
            this.loadStates();
        },

        methods: {
            // Entities are translated to the content language by default, while the rest of the form uses the user's locale
            async getUserContext() {
                const criteria = new Criteria(1, 1);
                criteria.addFilter(Criteria.equals('translationCode.code', this.swInlineSnippetLocale));
                const language = (await this.repositoryFactory.create('language').search(criteria)).first();

                return language ? { ...Shopware.Context.api, languageId: language.id } : Shopware.Context.api;
            },

            async loadStates() {
                const criteria = new Criteria(1, 500);
                criteria.addAssociation('stateMachine');
                criteria.addFilter(Criteria.equalsAny(
                    'stateMachine.technicalName',
                    this.options.map((machine) => machine.id),
                ));
                criteria.addSorting(Criteria.sort('name'));

                try {
                    const states = await this.repositoryFactory.create('state_machine_state')
                        .search(criteria, await this.getUserContext());
                    this.states = [...states];
                } catch {
                    this.createNotificationError({
                        message: this.$tc('global.notification.notificationLoadingDataErrorMessage'),
                    });
                } finally {
                    this.isLoading = false;
                }
            },
        },
    });
}
