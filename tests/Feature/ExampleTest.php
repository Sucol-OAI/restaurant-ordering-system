<?php

it('directs visitors to the staff sign-in screen', function () {
    $response = $this->get('/');

    $response->assertRedirect(route('login'));
});
