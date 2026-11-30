<?php

use App\Models\User;

it('redirects guests home to login', function () {
    $this->get(route('home'))->assertRedirect('/login');
});

it('redirects authenticated users home to generate', function () {
    $this->actingAs(User::factory()->create())->get(route('home'))->assertRedirect('/generate');
});
