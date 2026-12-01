<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * Thrown when the LDAP directory cannot be reached (as opposed to wrong credentials).
 */
class LdapUnavailableException extends RuntimeException {}
