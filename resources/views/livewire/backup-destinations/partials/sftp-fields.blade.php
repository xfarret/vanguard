{{-- SFTP destination fields, shared by the create and update forms. --}}
<x-notice
    type="info"
    class="mt-4"
    title="{{ __('About SFTP Destinations') }}"
    text="{{ __('Vanguard logs in to this server with its own SSH key, then copies each backup into the directory below. Add the Vanguard public key to the authorized_keys of this user.') }}"
/>

@if (ssh_keys_exist())
    @php
        $authorizeKeyCommand = sprintf("mkdir -p ~/.ssh && echo '%s' >> ~/.ssh/authorized_keys", trim(get_ssh_public_key()));
    @endphp

    <div class="mt-4" x-data="{ copied: false }">
        <x-input-label for="sftpPublicKey" :value="__('Public SSH Key')" class="mb-2" />
        <div
            class="relative overflow-hidden rounded-lg border border-gray-200 bg-gray-50 dark:border-gray-600 dark:bg-gray-700"
        >
            <div
                id="sftpPublicKey"
                class="overflow-x-auto whitespace-pre-wrap break-all p-4 pr-12 font-mono text-sm text-gray-800 dark:text-gray-200"
                x-ref="sshKey"
                style="max-height: 200px"
            >{{ $authorizeKeyCommand }}</div>
            <div class="absolute right-2 top-2">
                <button
                    type="button"
                    class="rounded-md bg-white p-1 text-gray-400 transition-colors duration-200 hover:text-gray-600 focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:ring-offset-2 dark:bg-gray-600 dark:hover:text-gray-300"
                    @click="
                        navigator.clipboard.writeText($refs.sshKey.innerText);
                        copied = true;
                        setTimeout(() => copied = false, 2000);
                    "
                >
                    <span x-show="!copied">@svg('hugeicons-task-01', 'h-5 w-5')</span>
                    <span x-show="copied" x-cloak>
                        @svg('hugeicons-task-done-02', 'h-5 w-5 text-green-500')
                    </span>
                </button>
            </div>
        </div>
        <x-input-explain>
            {{ __('Run this command on the destination server, as the user below.') }}
        </x-input-explain>
    </div>
@endif

<div class="mt-4 flex flex-col space-y-4 md:flex-row md:space-x-6 md:space-y-0">
    <div class="w-full md:w-4/6">
        <x-input-label for="sftpHost" :value="__('Host')" />
        <x-text-input id="sftpHost" class="mt-1 block w-full" type="text" wire:model="sftpHost" name="sftpHost" />
        <x-input-error :messages="$errors->get('sftpHost')" class="mt-2" />
    </div>
    <div class="w-full md:w-2/6">
        <x-input-label for="sftpPort" :value="__('SSH Port')" />
        <x-text-input id="sftpPort" class="mt-1 block w-full" type="number" wire:model="sftpPort" name="sftpPort" />
        <x-input-error :messages="$errors->get('sftpPort')" class="mt-2" />
    </div>
</div>

<div class="mt-4 flex flex-col space-y-4 md:flex-row md:space-x-6 md:space-y-0">
    <div class="w-full md:w-3/6">
        <x-input-label for="sftpUsername" :value="__('SSH Username')" />
        <x-text-input
            id="sftpUsername"
            class="mt-1 block w-full"
            type="text"
            wire:model="sftpUsername"
            name="sftpUsername"
        />
        <x-input-error :messages="$errors->get('sftpUsername')" class="mt-2" />
    </div>
    <div class="w-full md:w-3/6">
        <x-input-label for="sftpPath" :value="__('Base Directory')" />
        <x-text-input
            id="sftpPath"
            class="mt-1 block w-full"
            type="text"
            wire:model="sftpPath"
            name="sftpPath"
            placeholder="/var/backups/vanguard"
        />
        <x-input-error :messages="$errors->get('sftpPath')" class="mt-2" />
        <x-input-explain>
            {{ __('An absolute path. The directory of a backup task is created inside it.') }}
        </x-input-explain>
    </div>
</div>
