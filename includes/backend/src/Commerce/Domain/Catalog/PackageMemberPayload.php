<?php
declare(strict_types=1);
namespace WebEngine\Backend\Commerce\Domain\Catalog;

/**
 * The package member form, and the limit PHP puts on how much of it arrives.
 *
 * A package may hold a hundred members. One member row posts eighteen input
 * variables, so a full package form asks PHP for more than a thousand of
 * them. PHP stops reading a request body once it has read the number of
 * variables it was configured for, and it stops quietly: the variables it
 * never read are simply not in the request, and nothing reports the loss. A
 * truncated form would save a package with fewer members than the operator
 * wrote, and the last member could be saved with half of its fields.
 *
 * The editor therefore says how many rows it rendered, and this class
 * compares that number with the rows that actually arrived. A form that did
 * not arrive whole is refused, and nothing is written.
 *
 * The rule lives here, beside the catalogue it protects, so the editor, the
 * save and the preview all ask the same question the same way.
 */
final class PackageMemberPayload
{
    /** The most members one package may hold. */
    public const MEMBER_LIMIT = 100;

    /**
     * The input variables one member row posts.
     *
     * The row carries the inclusion marker, the source, the product
     * reference, the quantity and the twelve item fields. A new row also
     * carries a second inclusion marker, because its hidden marker and its
     * checkbox share a name. The count is the largest a row can reach, so a
     * ceiling derived from it is never an overstatement.
     */
    public const FIELDS_PER_MEMBER = 18;

    /**
     * The input variables the package form spends on everything that is not
     * a member: the security token, the action, the identifier, the code,
     * the name, the description, the availability switch, the count of the
     * rows this form carries, and the one button a reorder or a removal
     * posts.
     */
    public const FORM_FIELDS = 10;

    /** The largest count a form may declare. */
    private const DECLARED_CEILING = 1000;

    /**
     * The number of member rows the form said it posted.
     *
     * @param array<string,mixed> $input
     * @return int|null Null when the form did not say. A client that posts
     *   members without the editor has no count to declare, and the historic
     *   meaning of such a request is kept.
     * @throws \DomainException when the form declared something that is not
     *   a number of rows.
     */
    public static function declaredCount(array $input): ?int
    {
        if (!array_key_exists('member_count', $input)) return null;
        $value = $input['member_count'];
        if (is_int($value)) {
            $text = (string)$value;
        } elseif (is_string($value)) {
            $text = trim($value);
        } else {
            throw new \DomainException('The package member count is not a number of rows.');
        }
        if (!preg_match('/^[0-9]{1,4}$/D', $text)) {
            throw new \DomainException('The package member count is not a number of rows.');
        }
        $count = (int)$text;
        if ($count > self::DECLARED_CEILING) {
            throw new \DomainException('The package member count is not a number of rows.');
        }
        return $count;
    }

    /**
     * The member rows that arrived.
     *
     * @param array<string,mixed> $input
     */
    public static function receivedCount(array $input): int
    {
        $members = $input['members'] ?? null;
        if (!is_array($members)) return 0;
        $count = 0;
        foreach ($members as $member) {
            if (is_array($member)) $count++;
        }
        return $count;
    }

    /**
     * Whether the form arrived whole.
     *
     * PHP drops the tail of a request body, so a form that was cut short
     * always arrives with fewer rows than it declared. A form that declared
     * nothing is not judged here: it never told us what it was going to send.
     */
    public static function isComplete(?int $declared, int $received): bool
    {
        if ($declared === null) return true;
        return $received >= $declared;
    }

    /**
     * The number of input variables this server reads from one request.
     *
 * A value of zero or less means PHP reads without a limit, and then the
 * package limit is the only ceiling that applies.
     */
    public static function maxInputVars(): int
    {
        $limit = ini_get('max_input_vars');
        if (!is_numeric($limit)) return 0;
        return (int)$limit;
    }

    /**
     * The most members one save may carry on this server.
     *
     * The number is a conservative estimate: a member row posts at most
     * eighteen variables, so a form that stays inside the estimate always
     * arrives whole.
     */
    public static function ceiling(): int
    {
        $limit = self::maxInputVars();
        if ($limit <= 0) return self::MEMBER_LIMIT;
        $room = $limit - self::FORM_FIELDS;
        if ($room <= 0) return 0;
        return max(0, min(self::MEMBER_LIMIT, intdiv($room, self::FIELDS_PER_MEMBER)));
    }

    /**
     * Refuse a package form that did not arrive whole.
     *
     * @param array<string,mixed> $input
     * @throws \DomainException
     */
    public static function assertComplete(array $input): void
    {
        $declared = self::declaredCount($input);
        $received = self::receivedCount($input);
        if (self::isComplete($declared, $received)) return;
        throw new \DomainException(self::truncationMessage((int)$declared, $received));
    }

    /**
     * Why the form did not arrive whole, in words an operator can act on.
     */
    public static function truncationMessage(int $declared, int $received): string
    {
        $limit = self::maxInputVars();
        $headline = 'The package form did not arrive whole: it declared '
            . $declared . ' ' . ($declared === 1 ? 'member' : 'members')
            . ' but only ' . $received . ' arrived, so nothing was saved.';
        if ($limit > 0 && $declared > self::ceiling()) {
            return $headline . ' This server reads ' . $limit . ' input variables per request, '
                . 'which carries about ' . self::ceiling() . ' members. Save a smaller package, '
                . 'or raise max_input_vars in the PHP settings.';
        }
        return $headline . ' Send the form again.';
    }
}
