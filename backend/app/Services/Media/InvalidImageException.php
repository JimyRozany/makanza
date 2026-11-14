<?php

namespace App\Services\Media;

use RuntimeException;

/** The uploaded file is not an acceptable image (message is safe to show to the user). */
class InvalidImageException extends RuntimeException {}
