<?php

use App\Models\User;
use Laravel\Fortify\Features;

beforeEach(function () {
    $this->skipUnlessFortifyHas(Features::registration());
});

test('registration screen can be rendered', function () {
    $response = $this->get(route('register'));

    $response->assertOk();
});

test('new users can register', function () {
    $response = $this->post(route('register.store'), [
        'name' => 'Test User',
        'email' => 'test@example.com',
        'password' => 'password',
        'password_confirmation' => 'password',
    ]);

    $this->assertAuthenticated();
    $response->assertRedirect(route('dashboard', absolute: false));
});

test('the first registration becomes administrator and later registrations have no document role', function (): void {
    $this->post(route('register.store'), [
        'name' => 'Library Owner',
        'email' => 'owner@example.test',
        'password' => 'password',
        'password_confirmation' => 'password',
    ])->assertRedirect(route('dashboard', absolute: false));

    $this->assertAuthenticated();
    expect(User::where('email', 'owner@example.test')->value('document_role'))->toBe('admin');
    $this->get('/admin/documents')->assertOk();

    $this->post(route('logout'));
    $this->post(route('register.store'), [
        'name' => 'New Staff',
        'email' => 'staff@example.test',
        'password' => 'password',
        'password_confirmation' => 'password',
    ])->assertRedirect(route('dashboard', absolute: false));
    expect(User::where('email', 'staff@example.test')->value('document_role'))->toBeNull();
    $this->get('/admin/documents')->assertForbidden();
});
