<?php
declare(strict_types=1);
namespace WebEngine\Backend\Payments\Stripe;

/** Authenticated callbacks use the same locked store transaction as all rewards. */
final class Service
{
    private $shop;
    private array $config;
    private Gateway $client;
    public function __construct($shop, array $config, Gateway $client) { $this->shop=$shop; $this->config=$config; $this->client=$client; }

    public function handle(array $event): string
    {
        $type=$event['type']??''; $object=$event['data']['object']??[];
        if (!in_array($type, ['checkout.session.completed','checkout.session.async_payment_succeeded','checkout.session.async_payment_failed','checkout.session.expired','charge.refunded','charge.dispute.created'], true)) return 'ignored';
        $test=!empty($this->config['stripe_test_mode']);
        if (($event['livemode']??null)!==!$test || !is_array($object)) throw new \DomainException('Stripe event mode mismatch.');
        if (strpos($type, 'checkout.session.')===0) {
            $token=$object['metadata']['webengine_order']??null;
            // The Stripe account may also serve other applications.
            if ($token===null) return 'ignored';
            if (!is_string($token)||!preg_match('/\A[a-f0-9]{64}\z/D',$token)) throw new \DomainException('Invalid Stripe order reference.');
            $order=$this->shop->getOrderByToken($token);
            if (!is_array($order)) throw new \RuntimeException('Stripe purchase is unavailable.');
            $binding=Gateway::validateSession($object,$order,$test,false);
            if (($order['gateway_txn_id']??'')!==$binding) throw new \RuntimeException('Stripe checkout binding is not ready.');
            if ($type==='checkout.session.expired'||$type==='checkout.session.async_payment_failed') return 'unpaid';
            if (($object['payment_status']??null)!=='paid') return 'pending';
            Gateway::validateSession($object,$order,$test);
            // A reversal can precede the positive notification. Never reinstate it.
            if (in_array($order['status'],['refund_review','refunded'],true)) return 'review';
            $this->shop->completeVerifiedOrder($token,$binding,'stripe',$object);
            return 'delivered';
        }
        $intent=$object['payment_intent']??null;
        if (!is_string($intent)||!preg_match('/\Api_[A-Za-z0-9]+\z/D',$intent)) throw new \DomainException('Invalid Stripe reversal.');
        $payment=$this->client->request('GET','/v1/payment_intents/'.$intent);
        if (($payment['id']??null)!==$intent||($payment['livemode']??null)!==!$test) throw new \DomainException('Stripe reversal mode mismatch.');
        $token=$payment['metadata']['webengine_order']??null;
        if ($token===null) return 'ignored';
        if (!is_string($token)||!preg_match('/\A[a-f0-9]{64}\z/D',$token)) throw new \DomainException('Invalid Stripe reversal reference.');
        $order=$this->shop->getOrderByToken($token);
        if (!is_array($order)||($order['gateway']??'')!=='stripe') throw new \RuntimeException('Stripe purchase is unavailable.');
        $binding=(string)($order['gateway_txn_id']??'');
        if (!preg_match('/\A(?:live|test):(cs_(?:test|live)_[A-Za-z0-9]+)\z/D',$binding,$match)) throw new \RuntimeException('Stripe checkout binding is not ready.');
        $session=$this->client->request('GET','/v1/checkout/sessions/'.$match[1]);
        if (Gateway::validateSession($session,$order,$test)!==$binding||($session['payment_intent']??null)!==$intent) throw new \DomainException('Stripe reversal does not match checkout.');
        if ($type==='charge.refunded' && (!is_int($object['amount_refunded']??null)||$object['amount_refunded']<1)) throw new \DomainException('Invalid Stripe refund amount.');
        $this->shop->stripeReview($token,$session);
        return 'review';
    }
}