<?php

it('redirige la raíz a las solicitudes', function () {
    $this->get('/')->assertRedirect('/solicitudes');
});
