<?php

it('muestra el portal de solicitudes en la raíz', function () {
    $this->get('/')->assertOk()->assertSee('Tu RUT');
});
