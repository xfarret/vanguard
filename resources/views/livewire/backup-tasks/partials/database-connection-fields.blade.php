<div class="mt-4">
    <x-input-label for="databaseType" :value="__('Database Type')" />
    <x-select id="databaseType" class="mt-1 block w-full" wire:model.live="databaseType" name="databaseType">
        @foreach ($this->databaseTypeOptions() as $value => $optionLabel)
            <option value="{{ $value }}">{{ $optionLabel }}</option>
        @endforeach
    </x-select>
    <x-input-error :messages="$errors->get('databaseType')" class="mt-2" />
    <x-input-explain>
        {{ __('Vanguard detects the database type from the clients installed on the remote server, and picks MySQL when both are installed. Choose the type to skip the detection.') }}
    </x-input-explain>
</div>
<div class="mt-4 flex flex-col space-y-4 sm:flex-row sm:space-x-6 sm:space-y-0">
    <div class="w-full sm:w-2/3">
        <x-input-label for="databaseHost" :value="__('Database Host')" />
        <x-text-input
            id="databaseHost"
            class="mt-1 block w-full"
            type="text"
            wire:model="databaseHost"
            placeholder="localhost"
            name="databaseHost"
        />
        <x-input-error :messages="$errors->get('databaseHost')" class="mt-2" />
    </div>
    <div class="w-full sm:w-1/3">
        <x-input-label for="databasePort" :value="__('Database Port')" />
        <x-text-input
            id="databasePort"
            class="mt-1 block w-full"
            type="text"
            inputmode="numeric"
            wire:model="databasePort"
            placeholder="{{ $databaseType === 'postgresql' ? '5432' : ($databaseType === 'mysql' ? '3306' : '') }}"
            name="databasePort"
        />
        <x-input-error :messages="$errors->get('databasePort')" class="mt-2" />
    </div>
</div>
<x-input-explain>
    {{ __('Leave empty to back up the database server of the remote server. Otherwise, the dump still runs on the remote server, which must reach this host and have the database client installed. Use 127.0.0.1 rather than localhost to connect to a local MySQL server over TCP.') }}
</x-input-explain>
