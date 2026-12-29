<?php
declare(strict_types=1);
namespace WebEngine\Backend\Payments\Xsolla;

/** Retains bounded status/code and a provider trace ID, never payloads or credentials. */
final class CheckoutException extends \RuntimeException
{
    private string $diagnosticId;
    private ?string $providerRequestId;

    private function __construct(string $diagnosticId,?string $providerRequestId)
    {
        parent::__construct('Xsolla checkout request was not confirmed.');
        $this->diagnosticId=$diagnosticId;
        $this->providerRequestId=$providerRequestId;
    }

    public static function rejected(string $stage,int $status,$response): self
    {
        $stages=['token'=>'TOKEN','order'=>'ORDER','catalog'=>'CATALOG'];
        if(!isset($stages[$stage]))throw new \InvalidArgumentException('Invalid Xsolla checkout stage.');
        $status=$status>=100&&$status<=599?$status:0;
        $id='XSOLLA_'.$stages[$stage].'_HTTP_'.$status;
        $providerRequestId=null;
        if(is_string($response)&&strlen($response)<=65536) {
            $data=json_decode($response,true,16,JSON_BIGINT_AS_STRING);
            $code=is_array($data)?($data['errorCode']??null):null;
            if((is_int($code)||is_string($code))&&preg_match('/\A[0-9]{1,10}\z/D',(string)$code))$id.='_CODE_'.$code;
            // Catalog transactionId identifies the failed API request, not a payment token.
            // Accept only hexadecimal IDs/UUIDs; arbitrary error fields remain excluded.
            $trace=is_array($data)?($data['transactionId']??null):null;
            if(is_string($trace)&&preg_match('/\A(?:[a-fA-F0-9]{16,64}|[a-fA-F0-9]{8}(?:-[a-fA-F0-9]{4}){3}-[a-fA-F0-9]{12})\z/D',$trace))$providerRequestId=$trace;
        }
        return new self($id,$providerRequestId);
    }

    public function diagnosticId(): string { return $this->diagnosticId; }
    public function providerRequestId(): ?string { return $this->providerRequestId; }
}
