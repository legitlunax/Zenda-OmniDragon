<?php
declare(strict_types=1);
namespace WebEngine\Backend\Commerce\Contracts;

/**
 * The names a deployment presents for the items it trades.
 *
 * The item vocabulary is structural: it names the MU Online item groups and
 * the excellent options an item may carry, and it needs neither a connection
 * nor any deployment state. It used to live as static tables on the market
 * service, which meant a page, a template and an HTTP route either named that
 * service or built one, and a deployment could not present its own names.
 *
 * A consumer that shows an item group asks the vocabulary it was given.
 */
interface ItemVocabularyInterface
{
    /**
     * The item groups, keyed by their group number.
     *
     * @return array<int|string,string>
     */
    public function groups(): array;

    /**
     * The excellent option definitions, keyed by equipment type.
     *
     * @return array<string,array<string,mixed>>
     */
    public function excellentOptions(): array;

    /**
     * The excellent options flattened into one row per option identifier.
     *
     * @return array<string,array<string,mixed>>
     */
    public function excellentOptionMap(): array;
}
