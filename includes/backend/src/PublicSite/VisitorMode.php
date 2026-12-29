<?php
declare(strict_types=1);
namespace WebEngine\Backend\PublicSite;

/** Public feature introductions only: no account reads, service calls or actions. */
final class VisitorMode
{
    public static function page(string $module): array
    {
        $pages = [
            'itemmarket' => ['Item Market', 'fa-store', 'Discover the player trading marketplace.', [
                ['Browse player trades', 'Signed-in players can browse the available listings and inspect item details.'],
                ['Buy and sell equipment', 'Use eligible warehouse items to create listings or purchase equipment from other players.'],
                ['Manage your listings', 'Track your own sales and manage listings from your account.'],
            ]],
            'workshop' => ['Workshop', 'fa-hammer', 'Explore the equipment crafting and mixing system.', [
                ['Discover recipes', 'Review configured recipes, ingredient requirements and possible outcomes after signing in.'],
                ['Prepare ingredients', 'Choose eligible items from your own warehouse for a mix.'],
                ['Craft and recover', 'Submit a mix and review its result through your account. Success rates and costs depend on the recipe.'],
            ]],
            'vipshop' => ['VIP Shop', 'fa-crown', 'Discover VIP membership and account currency packages.', [
                ['Explore VIP options', 'Sign in to review configured membership packages, durations and benefits.'],
                ['Discover currency packages', 'Review available account currency packages and their current prices after logging in.'],
                ['Manage your orders', 'Create an order and follow its payment status securely from your own account. Products and payment methods depend on server configuration.'],
            ]],
            'voteshop' => ['Community Rewards', 'fa-gift', 'Support the community and discover its reward activities.', [
                ['Vote and participate', 'See the voting opportunities available to your account.'],
                ['Share and connect', 'Discover configured social-sharing activities and Discord account linking.'],
                ['Exchange your points', 'Review your balance and available exchanges after signing in. Rewards depend on server configuration.'],
            ]],
            'guilds' => ['Guilds', 'fa-shield-halved', 'Find your community and build your guild together.', [
                ['Discover guilds', 'Explore the guild directory and membership options after signing in.'],
                ['Join your guild', 'Use your own character to apply or join according to the guild\'s rules.'],
                ['Stay connected', 'Access member chat, invitations and management tools according to your permissions.'],
            ]],
            'lottery' => ['Lottery', 'fa-ticket', 'Discover community draws and how lottery rewards work.', [
                ['Available draws', 'Sign in to see draws for which your account is eligible, including deadlines and prizes.'],
                ['Reserve your place', 'Enter an available draw using your account. Eligibility and participant limits apply.'],
                ['Claim your prizes', 'Check your own winning awards and claim eligible rewards before their deadlines.'],
            ]],
            'supporttickets' => ['Support Tickets', 'fa-headset', 'Get help from the server support team.', [
                ['Open a private ticket', 'Sign in to describe your issue and contact the support team.'],
                ['Follow your conversation', 'Read staff replies and add information to your own ticket thread.'],
                ['Keep account details private', 'Ticket contents and support history are not shown to visitors. Never share your password.'],
            ]],
            'warehouse' => ['Warehouse', 'fa-vault', 'Inspect and manage your vault storage.', [
                ['Multi-vault storage', 'Sign in to access your primary and extended warehouse vaults.'],
                ['Live 2D visualizer', 'View your stored items, stats, and item levels in real time.'],
                ['Active vault switching', 'Switch your active in-game warehouse vault safely when offline.'],
            ]],
            'giftcode' => ['Gift Codes', 'fa-gift', 'Redeem promotional and event reward codes.', [
                ['Claim exclusive codes', 'Sign in to redeem promotional gift codes for your account.'],
                ['Instant delivery', 'Receive configured credits, Zen, VIP access and items directly.'],
                ['Account and character rewards', 'Rewards are safely bound and delivered to your chosen character.'],
            ]],
            'battlepass' => ['Battle Pass', 'fa-trophy', 'Discover the season pass, its rewards and the altar that turns your progress into pass experience.', [
                ['Follow your season', 'Sign in to see your pass level, your experience and every reward you can claim.'],
                ['Sacrifice for power', 'Turn eligible EXP, Resets and Grand Resets into pass experience after reviewing the offer.'],
                ['Unlock the elite track', 'Review the elite pass and the additional rewards it adds to your season.'],
            ]],
        ];
        if (!isset($pages[$module])) throw new \InvalidArgumentException('Unknown visitor module.');
        [$title, $icon, $intro, $features] = $pages[$module];
        return ['key'=>$module, 'title'=>$title, 'icon'=>$icon, 'intro'=>$intro, 'features'=>$features];
    }

    public static function render(string $module): void
    {
        $visitorPage = self::page($module);
        // Forged guest actions must never reach a private controller or service.
        $visitorBlocked = !in_array(strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET')), ['GET', 'HEAD'], true);
        if ($visitorBlocked) http_response_code(403);
        $template = defined('__PATH_TEMPLATE_ROOT__') ? __PATH_TEMPLATE_ROOT__.'inc/visitor-mode.php' : '';
        if (!is_file($template)) $template = dirname(__DIR__, 4).'/templates/default/inc/visitor-mode.php';
        require $template;
    }
}
