<?php
declare(strict_types=1);
namespace WebEngine\Backend\Payments\Xsolla;
final class WebhookException extends \DomainException
{
    private string $xsollaCode;
    public function __construct(string $code, string $message) { parent::__construct($message); $this->xsollaCode=$code; }
    public function xsollaCode(): string { return $this->xsollaCode; }
}
