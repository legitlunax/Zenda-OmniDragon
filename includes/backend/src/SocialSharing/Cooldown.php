<?php
declare(strict_types=1);
namespace WebEngine\Backend\SocialSharing;
final class Cooldown extends \DomainException
{
    public int $seconds;
    public function __construct(int $seconds)
    {
        $this->seconds=max(1,$seconds);
        parent::__construct('This platform has already rewarded your account. Try again in '.(int)ceil($this->seconds/60).' minutes.');
    }
}
