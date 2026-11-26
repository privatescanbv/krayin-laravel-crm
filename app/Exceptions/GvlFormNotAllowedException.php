<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * Een formulieractie die de regels niet toestaan; de melding is bedoeld voor de gebruiker.
 */
class GvlFormNotAllowedException extends RuntimeException {}
