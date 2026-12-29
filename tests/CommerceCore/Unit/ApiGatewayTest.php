<?php
declare(strict_types=1);

use ZendaMod\CommerceCore\Api\CommerceCoreException;
use ZendaMod\CommerceCore\Api\GiftCodeGateway;
use ZendaMod\CommerceCore\Api\LotteryGateway;
use ZendaMod\CommerceCore\Contracts\ActionableErrorInterface;

/**
 * The gateways that wrap a backend feature behind one door.
 *
 * Every player-facing feature that is not the market, the webshop or the
 * Workshop reaches Commerce Core through one of these. They own the error
 * boundary the kernel claims Commerce Core provides: a business rule keeps the
 * message a player can act on, and anything unexpected is reduced to a safe
 * sentence so a driver message, a table name or a credential cannot reach a
 * page.
 *
 * Nothing about that was proven before, so this suite is where it is proven.
 */
return static function (callable $check, callable $throws): void {

    /** A lottery service that can be told to misbehave in a chosen way. */
    $lottery = new class {
        public array $calls = [];
        public string $failure = '';
        public array $claimed = [];
        public function installed(): bool { $this->calls[] = ['installed']; return true; }
        public function playerView(string $a, int $u): array { $this->calls[] = ['view', $a, $u]; return ['entries' => 1]; }
        public function join(int $id, string $a, int $u): void
        {
            $this->calls[] = ['join', $id, $a, $u];
            $this->fail('The lottery is closed.');
        }
        public function claim(int $award, string $a, int $u, ?string $c = null): bool
        {
            $this->calls[] = ['claim', $award, $a, $u, $c];
            $this->fail('This award belongs to another account.');
            return $c !== null;
        }
        public function characters(string $a): array { $this->calls[] = ['characters']; return [['name' => 'Hero']]; }
        public function choices(): array { return ['credit:1' => 'Vote Points']; }
        public function catalog(int $p): array { return []; }
        public function find(int $id) { return $id === 7 ? null : ['id' => $id]; }
        public function history(int $id, int $p): array { return []; }
        // Deliberately untyped: a legacy feature answers with strings, and the
        // gateway exists to normalise that rather than to pass it on.
        public function save(?int $id, string $staff, array $input) { return '42'; }
        public function setEnabled(int $id, string $staff, bool $on): void {}
        public function delete(int $id, string $staff): void {}
        public function end(int $id, string $actor, bool $auto = false) { return '3'; }
        public function endDue(int $limit): int { $this->calls[] = ['endDue', $limit]; return 0; }
        public function setWinnerMessage(int $l, int $a, string $acc, string $staff, string $m): void {}
        private function fail(string $message): void
        {
            if ($this->failure === 'domain') throw new DomainException($message);
            if ($this->failure === 'argument') throw new InvalidArgumentException($message);
            if ($this->failure === 'driver') throw new RuntimeException('SQLSTATE[08001] server=tcp:10.0.0.5 user=sa password=hunter2');
        }
    };

    $lotteryGateway = static function () use ($lottery): LotteryGateway {
        return new LotteryGateway(static fn() => $lottery, null);
    };

    // -- A business rule keeps the message a player can act on --
    $lottery->failure = 'domain';
    try {
        $lotteryGateway()->join(4, 'Tester', 7);
        $check(false, 'A refused join is reported');
    } catch (CommerceCoreException $error) {
        $check($error->getMessage() === 'The lottery is closed.', 'A business rule keeps the message a player can act on');
        $check($error->errorCode() === CommerceCoreException::REJECTED, 'A business rule is reported as a rejection, not as an outage');
    }

    // -- Anything unexpected never reaches a page --
    $lottery->failure = 'driver';
    try {
        $lotteryGateway()->claim(9, 'Tester', 7);
        $check(false, 'A driver failure is reported');
    } catch (CommerceCoreException $error) {
        $check($error->getMessage() === 'The commerce service is unavailable.', 'An unexpected failure is reduced to a safe sentence');
        $check($error->errorCode() === CommerceCoreException::UNAVAILABLE, 'An unexpected failure is reported as an outage');
        // What a module may read: the message and the payload, and nothing else.
        $haystack = $error->getMessage() . ' ' . json_encode($error->payload());
        foreach (['SQLSTATE', 'password', 'hunter2', '10.0.0.5', 'user=sa'] as $secret) {
            $check(stripos($haystack, $secret) === false, 'A driver detail never reaches a module through the gateway: ' . $secret);
        }
        $check($error->getPrevious() instanceof RuntimeException, 'The original failure is kept for the report but not for the module');
        $previous = $error->getPrevious();
        $check($previous !== null && stripos($previous->getMessage(), 'SQLSTATE') !== false, 'The report still keeps the driver detail an operator needs to diagnose it');
        $check(array_keys($error->payload()) === ['error', 'message'], 'The payload a module may show carries a code and a message only');
    }

    $lottery->failure = 'argument';
    try {
        $lotteryGateway()->claim(9, 'Tester', 7);
        $check(false, 'An unusable request is reported');
    } catch (CommerceCoreException $error) {
        $check($error->getMessage() === 'The commerce request is invalid.', 'An unusable request is answered without echoing it back');
        $check($error->errorCode() === CommerceCoreException::REJECTED, 'An unusable request is a rejection');
    }

    // -- A feature that is not installed is a normal, reportable state --
    $missing = new LotteryGateway(static function (): object { throw new RuntimeException('no such table ZendaWeb_LOTTERIES'); }, null);
    try {
        $missing->installed();
        $check(false, 'A missing feature is reported');
    } catch (CommerceCoreException $error) {
        $check($error->errorCode() === CommerceCoreException::UNAVAILABLE, 'A feature that cannot be resolved is an outage, not a fatal error');
        $check($error->getMessage() === 'The lottery is temporarily unavailable. Please try again or contact support.', 'A missing feature gets the sentence its own feature wrote');
        $check(stripos($error->getMessage(), 'ZendaWeb_LOTTERIES') === false, 'The missing table name is not shown to a player');
    }
    // The kernel's factories are typed, so this branch only defends a factory
    // that was written without a return type. It is still reachable, and it is
    // still the difference between a safe message and a fatal error.
    $notAService = new LotteryGateway(static function () { return 'not an object'; }, null);
    try {
        $notAService->installed();
        $check(false, 'A feature that resolves to nothing is reported');
    } catch (CommerceCoreException $error) {
        $check($error->errorCode() === CommerceCoreException::UNAVAILABLE, 'A feature that resolves to nothing is an outage, not a fatal error');
    }

    // -- A feature is paid for only when it is used --
    $resolved = 0;
    $lazy = new LotteryGateway(static function () use (&$resolved, $lottery): object { $resolved++; return $lottery; }, null);
    $check($resolved === 0, 'A gateway builds nothing until a module asks for something');
    $lazy->installed();
    $lazy->catalog(1);
    $check($resolved === 1, 'The wrapped feature is resolved once per request, not once per call');

    // -- A legacy value is a number a module can use --
    $lottery->failure = '';
    $check($lotteryGateway()->save(null, 'Admin', []) === 42, 'A feature that returns a numeric string is answered with an integer');
    $check($lotteryGateway()->end(3, 'Admin') === 3, 'A draw count is answered as an integer');
    $lotteryGateway()->endDue(0);
    $lotteryGateway()->endDue(5000);
    $due = array_values(array_filter($lottery->calls, static fn(array $c): bool => $c[0] === 'endDue'));
    $check(array_column($due, 1) === [1, 100], 'A due-lottery sweep is clamped instead of trusted');

    // -- An answer a module renders --
    $check($lotteryGateway()->find(7) === null, 'A lottery that no longer exists is reported as nothing, not as an empty row');
    $check($lotteryGateway()->find(8) === ['id' => 8], 'An existing lottery is passed through unchanged');
    $check($lotteryGateway()->characters('Tester') === [['name' => 'Hero']], 'A character list is always a list');
    $lottery->failure = '';
    $claim = $lotteryGateway()->claim(11, 'Tester', 7, 'Hero');
    $check($claim === ['claimed' => true, 'award' => 11], 'A claimed award answers what was claimed and which award');
    $claim = $lotteryGateway()->claim(11, 'Tester', 7, null);
    $check($claim === ['claimed' => false, 'award' => 11], 'An award that was already claimed is an answer, not an error');
    $joined = $lotteryGateway()->join(4, 'Tester', 7);
    $check($joined['lottery'] === 4 && $joined['joined'] === true && isset($joined['view']), 'Joining answers with the state the player is left in');
    $check($lotteryGateway()->codeForReference('credit:1') === null, 'A prize reference reads as nothing when no currency gateway is bound');

    // -- Gift codes move money, so the boundary matters most here --
    $gift = new class {
        public array $calls = [];
        public string $failure = '';
        public function enabled(): bool { $this->calls[] = ['enabled']; return true; }
        public function characters(string $a): array { return ['Hero']; }
        public function history(string $a): array { return ['row']; }
        public function normalize($code): string { return strtoupper(trim((string)$code)); }
        public function redeem(string $a, $code, ?string $c, string $requestId): string
        {
            $this->calls[] = ['redeem', $a, $code, $c, $requestId];
            if ($this->failure === 'domain') throw new DomainException('That gift code has already been redeemed.');
            if ($this->failure === 'driver') throw new RuntimeException('SQLSTATE[42S02] Base table or view not found: ZendaWeb_GIFT_CODES_V2');
            return 'Starter Pack';
        }
        public function catalog(): array { return ['code']; }
        public function create(string $staff, array $in, array $rewards): string { return 'GIFT-ABC'; }
        public function setEnabled(int $id, bool $on): void {}
        public function delete(int $id): void {}
        public function codeHistory(int $id): array { return []; }
        public function choices(): array { return ['credit:1' => 'Vote Points']; }
        public function validateRewards(array $rewards): array { return $rewards; }
    };
    $gifts = static fn(): GiftCodeGateway => new GiftCodeGateway(static fn() => $gift, null);

    $check($gifts()->enabled() === true, 'The redemption page can ask whether codes may be redeemed right now');
    $check($gifts()->installed() === true, 'A gift service without an installed() check is treated as present rather than broken');
    $check($gifts()->characters('Tester') === ['Hero'], 'A character list is always a list');
    $check($gifts()->normalize('  abc-123 ') === 'ABC-123', 'A code is normalised the same way the service will hash it');
    $check($gifts()->redeem('Tester', 'abc', null, 'req-1') === 'Starter Pack', 'Redeeming answers with the title the player should see');
    $overview = $gifts()->overview('Tester', 'Hero');
    $check($overview['enabled'] === true && $overview['characters'] === ['Hero'] && $overview['history'] === ['row'] && $overview['selected'] === 'Hero', 'The redemption form is answered in one call');
    $choices = $gifts()->choices();
    $check($choices === ['credit:1' => ['reference' => 'credit:1', 'title' => 'Vote Points', 'code' => null]], 'A gift currency is labelled from the registry, and reads as nothing when no registry is bound');

    // -- The two reward sections answer the same question the same way --
    //
    // The lottery and the gift codes both ask a backend feature which
    // currencies a reward may be denominated in, and both backends answer
    // with the same legacy map: a wallet reference keyed to its title. The
    // gift code list kept the reference and attached the registry binding.
    // The lottery list ran that map through array_values() and answered with
    // a bare title, so the identity of a prize currency was destroyed by the
    // door it was supposed to pass through - and dev/tools/lottery-diagnostic.php
    // had to reach past this gateway to the service to get the reference back.
    $lotteryChoices = $lotteryGateway()->choices();
    $check($lotteryChoices === ['credit:1' => ['reference' => 'credit:1', 'title' => 'Vote Points', 'code' => null]],
        'A prize currency is labelled the same way a gift currency is, so one screen never has to learn two shapes');
    $check($lotteryChoices === $choices,
        'The lottery and the gift codes publish one reward currency shape, not two that drift apart');
    $check(array_keys($lotteryChoices) === ['credit:1'],
        'A reward currency list stays keyed by the reference a page looks it up by');

    $gift->failure = 'domain';
    try {
        $gifts()->redeem('Tester', 'abc', null, 'req-1');
        $check(false, 'A refused redemption is reported');
    } catch (CommerceCoreException $error) {
        $check($error->getMessage() === 'That gift code has already been redeemed.', 'A refused redemption keeps the sentence the service wrote');
        $check($error->errorCode() === CommerceCoreException::REJECTED, 'A refused redemption is a rejection, so a page can offer to retry');
    }

    $gift->failure = 'driver';
    try {
        $gifts()->redeem('Tester', 'abc', null, 'req-1');
        $check(false, 'A driver failure during redemption is reported');
    } catch (CommerceCoreException $error) {
        $check($error->getMessage() === 'The commerce service is unavailable.', 'A failed redemption never shows a driver message');
        $check(stripos(json_encode($error->payload()), 'ZendaWeb_GIFT_CODES_V2') === false, 'A redemption failure never names a table to the player');
    }

    // -- A rule the player can act on keeps its identity --
    //
    // A rule the player has to act on - a gift that needs a character - has
    // to survive the error boundary, because the page does more than repeat
    // the sentence: it keeps what the player typed and asks for one more
    // thing. A refusal keeps its sentence. An outage keeps neither.
    class CommerceCoreActionableRule extends \DomainException implements ActionableErrorInterface
    {
        public function __construct() { parent::__construct('Select a character.'); }
        public function ruleId(): string { return 'gift.character_required'; }
    }
    $rules = new class {
        public string $failure = '';
        public function enabled(): bool { return true; }
        public function redeem(string $account, $code, ?string $character, string $requestId): string
        {
            if ($this->failure === 'rule') throw new CommerceCoreActionableRule();
            if ($this->failure === 'refusal') throw new \DomainException('That gift code has already been redeemed.');
            if ($this->failure === 'outage') throw new \RuntimeException('SQLSTATE[HY000] driver text with a table name');
            return 'Starter Pack';
        }
    };
    $ruleGateway = new GiftCodeGateway(static fn() => $rules);
    $rules->failure = 'rule';
    try {
        $ruleGateway->redeem('Tester', 'abc', null, 'req-1');
        $check(false, 'A rule the player can act on is reported');
    } catch (CommerceCoreException $error) {
        $check($error->ruleId() === 'gift.character_required', 'A rule the player can act on keeps its identity through the error boundary');
        $check($error->playerMessage() === 'Select a character.', 'A rule the player can act on keeps the sentence the service wrote');
    }
    $rules->failure = 'refusal';
    try {
        $ruleGateway->redeem('Tester', 'abc', null, 'req-1');
        $check(false, 'A refusal is reported');
    } catch (CommerceCoreException $error) {
        $check($error->playerMessage() === 'That gift code has already been redeemed.', 'A refusal keeps the sentence the service wrote for the player');
        $check($error->ruleId() === null, 'A refusal that is not a rule carries no rule');
    }
    $rules->failure = 'outage';
    try {
        $ruleGateway->redeem('Tester', 'abc', null, 'req-1');
        $check(false, 'An outage is reported');
    } catch (CommerceCoreException $error) {
        $check($error->playerMessage() === null, 'An outage is not something a player may be shown');
        $check(stripos($error->getMessage(), 'SQLSTATE') === false, 'An outage never shows a driver message');
    }

    // -- Every module reaches a gateway the same way --
    //
    // The store, the vote shop, the lottery and the gift codes all name their
    // currencies as a legacy `credit:<id>` reference. The registry is what
    // knows which Commerce Core code that means. These four sections used to
    // ask the concrete gateway for the answer, which made the answer
    // untestable and the dependency impossible to replace; they now ask the
    // currency contract, so the question is asked of whoever owns the
    // registry.
    require_once dirname(__DIR__) . '/Support/CurrencyContractDouble.php';
    $registry = new CommerceCoreCurrencyContractDouble();
    $registry->bound = ['credit:7' => 'POINTS'];
    $boundLottery = new LotteryGateway(static fn() => $lottery, $registry);
    $check($boundLottery->codeForReference('credit:7') === 'POINTS', 'A prize reference is labelled with the Commerce Core currency the registry binds it to');
    $check($boundLottery->codeForReference('credit:8') === null, 'A reference the registry does not bind reads as nothing rather than an invented currency');
    $check($registry->asked === ['credit:7', 'credit:8'], 'The registry is the one place a legacy wallet reference is resolved');
    $registry->failure = 'driver';
    $check($boundLottery->codeForReference('credit:7') === null, 'A registry that fails is contained: the reference reads as nothing');
    $registry->failure = '';

    $gift->failure = '';
    $boundGifts = new GiftCodeGateway(static fn() => $gift, $registry);
    $check($boundGifts->codeForReference('credit:7') === 'POINTS', 'A gift currency is labelled with the registry currency');
    $boundChoices = $boundGifts->choices();
    $check($boundChoices['credit:1']['code'] === null, 'A gift currency the registry does not bind reads as nothing');
    $check(in_array('credit:1', $registry->asked, true), 'The gift currency list is labelled through the registry, not by the section');

    // The same two claims, asked of the lottery. The lottery gateway carries
    // the same currency contract and answers the same question one reference
    // at a time, but its own list never asked the registry at all: it dropped
    // the answer on the floor together with the reference.
    $registry->asked = [];
    $boundLotteryChoices = $boundLottery->choices();
    $check(in_array('credit:1', $registry->asked, true),
        'The prize currency list is labelled through the registry, not by the section');
    $check($boundLotteryChoices === $boundChoices,
        'A bound prize currency is labelled the same way a bound gift currency is');
    $check($boundLottery->choices() === $boundGifts->choices(),
        'One reward currency shape holds for both sections once the registry is bound');

    $root = dirname(__DIR__, 3);
    $kernel = (string)file_get_contents($root . '/includes/backend/src/Commerce/ItemCommerceFeatures.php');
    foreach (['store', 'rewards', 'lottery', 'gift_codes'] as $feature) {
        $needle = '$api->bind(' . "'" . $feature . "'" . ',';
        $check(strpos($kernel, $needle) !== false, 'The SDK binds the ' . $feature . ' gateway behind one door');
    }
    $consumers = [
        'modules/usercp/lottery.php' => 'lottery()',
        'modules/usercp/giftcode.php' => 'giftCodes()',
        'modules/usercp/vipshop.php' => 'store()',
        'modules/usercp/voteshop.php' => 'rewards()',
    ];
    foreach ($consumers as $consumer => $call) {
        $source = (string)file_get_contents($root . '/' . $consumer);
        $check(strpos($source, "get('commerce.api')") !== false && strpos($source, $call) !== false, 'The consumer reaches Commerce Core through the gateway: ' . $consumer);
        $check(strpos($source, "get('commerce.core')") === false, 'The consumer resolves no core service itself: ' . $consumer);
    }
};
