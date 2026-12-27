<?php

use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Livewire;
use Spatie\OneTimePasswords\Actions\ConsumeOneTimePasswordAction;
use Spatie\OneTimePasswords\Enums\ConsumeOneTimePasswordResult;
use Spatie\OneTimePasswords\Livewire\OneTimePasswordComponent;
use Spatie\OneTimePasswords\Notifications\OneTimePasswordNotification;
use Spatie\OneTimePasswords\Tests\TestSupport\Models\User;

beforeEach(function () {
    RateLimiter::clear('one-time-password-component-send-code.test@example.com');

    config()->set('auth.providers.users.model', User::class);

    config()->set('one-time-passwords.redirect_successful_authentication_to', '/home');

    $this->user = User::factory()->create([
        'email' => 'test@example.com',
        'remember_token' => null,
    ]);

    Notification::fake();
});

it('shows the email form by default', function () {
    Livewire::test(OneTimePasswordComponent::class)
        ->assertViewIs('one-time-passwords::livewire.email-form');
});

it('shows the one-time password form when email is provided during mount', function () {
    Livewire::test(OneTimePasswordComponent::class, ['email' => $this->user->email])
        ->assertSet('displayingEmailForm', false)
        ->assertSet('isFixedEmail', true)
        ->assertSet('email', $this->user->email)
        ->assertDontSeeHtml('wire:model="remember"')
        ->assertViewIs('one-time-passwords::livewire.one-time-password-form');
});

it('offers remember me only on the code form when enabled', function () {
    Livewire::test(OneTimePasswordComponent::class, ['showRememberMe' => true])
        ->assertDontSeeHtml('wire:model="remember"')
        ->set('email', $this->user->email)
        ->call('submitEmail')
        ->assertSeeHtml('type="checkbox"')
        ->assertSeeHtml('wire:model="remember"')
        ->assertSee(__('one-time-passwords::form.remember_me'))
        ->assertSet('remember', false);
});

it('uses custom redirect when provided', function () {
    Livewire::test(OneTimePasswordComponent::class, ['redirectTo' => '/custom-redirect'])
        ->assertSet('redirectTo', '/custom-redirect');
});

it('validates email is required', function () {
    Livewire::test(OneTimePasswordComponent::class)
        ->call('submitEmail')
        ->assertHasErrors(['email' => 'required']);
});

it('validates email format', function () {
    Livewire::test(OneTimePasswordComponent::class)
        ->set('email', 'not-an-email')
        ->call('submitEmail')
        ->assertHasErrors(['email' => 'email']);
});

it('shows error when user not found', function () {
    Livewire::test(OneTimePasswordComponent::class)
        ->set('email', 'nonexistent@example.com')
        ->call('submitEmail')
        ->assertHasErrors('email')
        ->assertSee('We could not find a user with that email address.');
});

it('sends one-time password when email is submitted', function () {
    Livewire::test(OneTimePasswordComponent::class)
        ->set('email', $this->user->email)
        ->call('submitEmail')
        ->assertSet('displayingEmailForm', false)
        ->assertNotDispatched('otp-resent')
        ->assertViewIs('one-time-passwords::livewire.one-time-password-form');

    Notification::assertSentTo($this->user, OneTimePasswordNotification::class);
});

it('can resend code', function () {
    Livewire::test(OneTimePasswordComponent::class, ['email' => $this->user->email])
        ->call('resendCode')
        ->assertDispatched('otp-resent')
        ->assertNotDispatched('otp-send-rate-limited');

    Notification::assertSentTo($this->user, OneTimePasswordNotification::class);
});

it('reports the remaining wait without replacing the code and allows a resend after the limit expires', function () {
    $this->freezeTime();

    $component = Livewire::test(OneTimePasswordComponent::class, ['showRememberMe' => true])
        ->set('email', $this->user->email)
        ->call('submitEmail')
        ->set('remember', true);

    for ($i = 1; $i < 10; $i++) {
        $component->call('resendCode');
    }

    $currentCode = $this->user->oneTimePasswords()->sole();
    $this->travel(18)->seconds();

    $component->set('oneTimePassword', $currentCode->password)
        ->call('resendCode')
        ->assertDispatched('otp-send-rate-limited', seconds: 42)
        ->assertNotDispatched('otp-resent')
        ->assertSet('oneTimePassword', $currentCode->password)
        ->assertSet('remember', true);

    Notification::assertCount(10);
    $this->assertModelExists($currentCode);

    $this->travel(42)->seconds();

    $component->call('resendCode')
        ->assertDispatched('otp-resent')
        ->assertNotDispatched('otp-send-rate-limited');

    Notification::assertCount(11);
    $this->assertModelMissing($currentCode);
});

it('validates one-time password is required', function () {

    Livewire::test(OneTimePasswordComponent::class)
        ->set('email', $this->user->email)
        ->set('displayingEmailForm', false)
        ->call('submitOneTimePassword')
        ->assertHasErrors(['oneTimePassword' => 'required']);
});

it('validates one-time password with custom rule', function () {
    $component = Livewire::test(OneTimePasswordComponent::class)
        ->set('email', $this->user->email)
        ->set('displayingEmailForm', false)
        ->set('oneTimePassword', 'invalid-otp');

    $component->call('submitOneTimePassword')
        ->assertHasErrors('oneTimePassword');
});

it('uses the configured action to consume a one-time password', function () {
    $oneTimePassword = $this->user->createOneTimePassword();
    $result = ConsumeOneTimePasswordResult::OneTimePasswordExpired;

    $action = $this->createMock(ConsumeOneTimePasswordAction::class);
    $action->expects($this->once())->method('execute')->willReturn($result);

    $this->instance($action::class, $action);
    config()->set('one-time-passwords.actions.consume_one_time_password', $action::class);

    Livewire::test(OneTimePasswordComponent::class, ['email' => $this->user->email])
        ->set('oneTimePassword', $oneTimePassword->password)
        ->call('submitOneTimePassword')
        ->assertHasErrors(['oneTimePassword' => $result->validationMessage()])
        ->assertNoRedirect();

    $this->assertGuest();
    $this->assertModelExists($oneTimePassword);
});

it('authenticates user when valid one-time password is provided', function () {
    $oneTimePassword = $this->user->createOneTimePassword();

    Livewire::test(OneTimePasswordComponent::class)
        ->set('email', $this->user->email)
        ->set('displayingEmailForm', false)
        ->set('oneTimePassword', $oneTimePassword->password)
        ->call('submitOneTimePassword')
        ->assertRedirect('/home');

    $this->assertAuthenticated();

    expect($this->user->fresh()->getRememberToken())->toBeEmpty();
    expect(cookie()->hasQueued(auth()->getRecallerName()))->toBeFalse();
});

it('remembers a login only when the checkbox is enabled and checked', function (bool $showRememberMe, bool $remember, bool $expected) {
    $oneTimePassword = $this->user->createOneTimePassword();

    Livewire::test(OneTimePasswordComponent::class, [
        'email' => $this->user->email,
        'showRememberMe' => $showRememberMe,
    ])
        ->set('remember', $remember)
        ->set('oneTimePassword', $oneTimePassword->password)
        ->call('submitOneTimePassword')
        ->assertRedirect('/home');

    $this->assertAuthenticatedAs($this->user);

    expect((bool) $this->user->fresh()->getRememberToken())->toBe($expected);
    expect(cookie()->hasQueued(auth()->getRecallerName()))->toBe($expected);
})->with([
    'hidden with a submitted value' => [false, true, false],
    'unchecked' => [true, false, false],
    'checked' => [true, true, true],
]);

it('does not allow the client to enable remember me', function () {
    Livewire::test(OneTimePasswordComponent::class, ['email' => $this->user->email])
        ->set('showRememberMe', true);
})->throws(CannotUpdateLockedPropertyException::class);

it('does not remember a user when the code is invalid', function () {
    $oneTimePassword = $this->user->createOneTimePassword();

    Livewire::test(OneTimePasswordComponent::class, [
        'email' => $this->user->email,
        'showRememberMe' => true,
    ])
        ->set('remember', true)
        ->set('oneTimePassword', "{$oneTimePassword->password}invalid")
        ->call('submitOneTimePassword')
        ->assertHasErrors('oneTimePassword')
        ->assertNoRedirect();

    $this->assertGuest();

    expect($this->user->fresh()->getRememberToken())->toBeEmpty();
    expect(cookie()->hasQueued(auth()->getRecallerName()))->toBeFalse();
});
