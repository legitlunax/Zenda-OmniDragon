<?php
declare(strict_types=1);
namespace WebEngine\Backend\CastleSiege;

/** Native result reads can continue when account membership cannot be certified. */
final class RosterUnavailable extends \DomainException {}
