<?php

namespace Ispgrid\Ipam\Import;

use RuntimeException;

/**
 * Why phpIPAM could not be read, in words for staff. It never holds the app code or phpIPAM's own answer.
 */
final class PhpIpamError extends RuntimeException {}
