@php use Flux\Flux; @endphp
<div
    x-data="{
        resent: false,
        seconds: 0,
        countDown(until) {
            this.seconds = Math.max(0, Math.ceil((until - Date.now()) / 1000))
            if (this.seconds > 0) setTimeout(() => this.countDown(until), 1000)
        }
    }"
    x-on:otp-resent.stop="resent = true; setTimeout(() => resent = false, 2000)"
    x-on:otp-send-rate-limited.stop="countDown(Date.now() + $event.detail.seconds * 1000)"
>
    <h2 class="text-lg font-medium text-gray-900 dark:text-gray-100">
        {{ __('one-time-passwords::form.one_time_password_form_title') }}
    </h2>
    <form wire:submit="submitOneTimePassword" class="mt-6 space-y-6">
        <div>
            @if(class_exists(Flux::class))
                <flux:otp
                    wire:model="oneTimePassword"
                    :length="config('one-time-passwords.password_length')"
                    :label="__('one-time-passwords::form.password_label')"
                />
            @else
                <label for="password" class="block font-medium text-sm text-gray-700 dark:text-gray-300">
                    {{ __('one-time-passwords::form.password_label') }}
                </label>
                <input
                    class="p-2 mt-1 block w-full border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 focus:border-indigo-500 dark:focus:border-indigo-600 focus:ring-indigo-500 dark:focus:ring-indigo-600 rounded-md shadow-sm"
                    type="text"
                    id="one_time_password"
                    wire:model="oneTimePassword"
                >
                @error('oneTimePassword')
                <p class="mt-2 text-sm text-red-600 dark:text-red-400 space-y-1">{{ $message }}</p>
                @enderror
            @endif
        </div>

        @if($showRememberMe)
            <label class="flex min-h-11 items-center gap-2 text-sm text-gray-700 dark:text-gray-300">
                <input
                    type="checkbox"
                    wire:model="remember"
                    class="rounded border-gray-300 text-indigo-600 shadow-sm focus:ring-indigo-500 dark:border-gray-700 dark:bg-gray-900"
                >
                {{ __('one-time-passwords::form.remember_me') }}
            </label>
        @endif

        <div>
            <button type="submit"
                    class="inline-flex items-center px-4 py-2 bg-gray-800 dark:bg-gray-200 border border-transparent rounded-md font-semibold text-xs text-white dark:text-gray-800 uppercase tracking-widest hover:bg-gray-700 dark:hover:bg-white focus:bg-gray-700 dark:focus:bg-white active:bg-gray-900 dark:active:bg-gray-300 focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:ring-offset-2 dark:focus:ring-offset-gray-800 transition ease-in-out duration-150">
                {{ __('one-time-passwords::form.submit_login_code_button') }}
            </button>
        </div>

        <button
            type="button"
            wire:click="resendCode"
            wire:loading.attr="disabled"
            wire:target="resendCode"
            x-bind:disabled="resent || seconds > 0"
            class="text-sm text-gray-600 dark:text-gray-400 enabled:cursor-pointer enabled:underline bg-transparent border-0 p-0 m-0 text-left transition-opacity duration-300"
        >
            <span wire:loading wire:target="resendCode">{{ __('one-time-passwords::form.sending_code') }}</span>
            <span wire:loading.remove wire:target="resendCode">
                <span x-show="!resent && !seconds">{{ __('one-time-passwords::form.resend_code') }}</span>
                <span x-cloak x-show="resent" aria-live="polite">{{ __('one-time-passwords::form.code_sent') }}</span>
                <span x-cloak x-show="seconds" x-text="@js(__('one-time-passwords::form.resend_in')).replace(':seconds', seconds)"></span>
            </span>
        </button>
    </form>
</div>
