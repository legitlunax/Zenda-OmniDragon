<?php
declare(strict_types=1);
namespace WebEngine\Backend\Commerce\Api;

/**
 * The one place a legacy wallet reference becomes a Commerce Core currency.
 *
 * Four features - the store, the vote shop, the lottery and the gift codes -
 * keep naming their currencies as legacy credit:<id> references, because that
 * is what their own configuration files say. The currency registry owns the
 * player visible name of each wallet, so "which Commerce Core currency is
 * this reference" is one question with one answer. It was written out four
 * times instead, once per gateway, and the four copies had already begun to
 * disagree about what to do with the answer.
 *
 * This is used inside gateways, which already carry the shared error boundary
 * from ApiGuard, so the public face of the rule can use it.
 */
trait TranslatesWalletReferences
{
    // The currency contract, not the concrete gateway. This only asks one
    // thing of it - which Commerce Core code a legacy wallet reference means -
    // and a contract is what makes that ask testable and replaceable.
    private ?CurrencyGatewayInterface $currencyRegistry = null;

    /**
     * Take the currency contract from a gateway constructor.
     *
     * The dependency stays optional on purpose: a deployment that has not
     * bound a currency registry still has to render its pages.
     */
    protected function bindCurrencyRegistry(?CurrencyGatewayInterface $registry): void
    {
        $this->currencyRegistry = $registry;
    }

    /**
     * The Commerce Core currency code of one legacy wallet reference.
     *
     * No registry, a reference the registry does not bind, and a registry
     * that fails all read as nothing. That is an answer rather than a guess:
     * the wallet is configured and the registry simply does not claim it, and
     * an empty label is better for a page than a currency code nobody vouched
     * for. A label must never take the page down.
     */
    protected function walletCurrencyCode(string $reference): ?string
    {
        if ($this->currencyRegistry === null) {
            return null;
        }
        try {
            return $this->currencyRegistry->codeForCreditReference($reference);
        } catch (\Throwable $error) {
            return null;
        }
    }

    /**
     * The same rule, behind the shared error boundary, for a module that asks
     * about a single reference rather than about a whole list.
     */
    public function codeForReference(string $reference): ?string
    {
        return $this->guard(function () use ($reference): ?string {
            return $this->walletCurrencyCode($reference);
        });
    }

    /**
     * One reward currency shape for every section that offers a choice.
     *
     * A backend answers with its own legacy map of reference to title. The
     * lottery and the gift codes used to reshape that map themselves and did
     * not reshape it the same way: the gift codes kept the reference and
     * attached the registry code, while the lottery ran the map through
     * array_values() and answered with a bare title. A page therefore could
     * not get from a prize back to the currency it pays in without going around
     * the gateway, and dev/tools/lottery-diagnostic.php did exactly that. The
     * shape is built once, here.
     *
     * @param array<mixed,string> $choices
     * @return array<string,array{reference:string,title:string,code:?string}>
     */
    protected function rewardCurrencyChoices(array $choices): array
    {
        $labelled = [];
        foreach ($choices as $reference => $title) {
            $reference = (string)$reference;
            $labelled[$reference] = [
                'reference' => $reference,
                'title' => (string)$title,
                'code' => $this->walletCurrencyCode($reference),
            ];
        }
        return $labelled;
    }
}
