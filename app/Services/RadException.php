<?php

namespace App\Services;

use RuntimeException;

/** Falla de una lectura con RAD. El mensaje se le muestra a la persona; el código es el estado HTTP. */
class RadException extends RuntimeException {}
