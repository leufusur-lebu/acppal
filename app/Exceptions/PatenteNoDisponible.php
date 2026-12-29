<?php

namespace App\Exceptions;

use DomainException;

/** La patente ya está aprobada para otro proveedor. */
class PatenteNoDisponible extends DomainException {}
