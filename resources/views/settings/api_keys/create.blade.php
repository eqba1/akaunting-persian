<x-layouts.admin>
    <x-slot name="title">
        {{ trans('general.title.new', ['type' => trans_choice('api_keys.api_keys', 1)]) }}
    </x-slot>

    <x-slot name="content">
        <x-form.container>
            <x-form id="api-key" route="api-keys.store">
                <x-form.section>
                    <x-slot name="head">
                        <x-form.section.head
                            title="{{ trans('general.general') }}"
                            description="{{ trans('api_keys.form_description.general') }}"
                        />
                    </x-slot>

                    <x-slot name="body">
                        <x-form.group.text name="name" label="{{ trans('api_keys.name') }}" />

                        <x-form.group.select
                            name="user_id"
                            label="{{ trans('api_keys.user') }}"
                            :options="$users"
                            :selected="user()->id"
                        />

                        <x-form.group.date
                            name="expires_at"
                            label="{{ trans('api_keys.expires_at') }}"
                            not-required
                            placeholder="{{ trans('api_keys.never_expires') }}"
                        />

                        <x-form.group.select
                            name="mcp_scope"
                            label="{{ trans('api_keys.mcp_scope') }}"
                            :options="[
                                'none' => trans('api_keys.mcp_scopes.none'),
                                'read' => trans('api_keys.mcp_scopes.read'),
                                'write' => trans('api_keys.mcp_scopes.write'),
                            ]"
                            :selected="'none'"
                            :clearable="'false'"
                            not-required
                        />

                        <div class="sm:col-span-6 text-xs text-gray-700 -mt-4">{{ trans('api_keys.mcp_scope_help') }}</div>
                    </x-slot>
                </x-form.section>

                <x-form.section>
                    <x-slot name="foot">
                        <x-form.buttons cancel-route="api-keys.index" />
                    </x-slot>
                </x-form.section>
            </x-form>
        </x-form.container>
    </x-slot>

    <x-script folder="settings" file="api-keys" />
</x-layouts.admin>
