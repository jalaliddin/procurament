<?php

namespace App\Exceptions;

use RuntimeException;

/** Obyekt holati allaqachon o‘zgargan (409) — masalan, takroriy tasdiqlash. */
class ConflictException extends RuntimeException {}
