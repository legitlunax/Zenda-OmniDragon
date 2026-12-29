<?php
declare(strict_types=1);
namespace WebEngine\Backend\Modules;
use WebEngine\Backend\Http\Request;
use WebEngine\Backend\Http\Response;
use WebEngine\Backend\Kernel;
final class EventsModule implements ModuleInterface
{
    public function manifest(): array { return ['id' => 'events', 'name' => 'Event calendar API', 'version' => '1.0.0', 'api_version' => 1, 'required' => false, 'depends' => ['system'], 'description' => 'Reuse the existing event calendar and server timezone through JSON.']; }
    public function register(Kernel $k): void
    {
        $k->router()->add('GET', '/events', static function (Request $r) use ($k): Response {
            $calendar = $k->services()->get('calendar');
            $settings = $calendar->config(); $limit = max(1, min(100, (int)($r->query['limit'] ?? 12)));
            $now = new \DateTimeImmutable('now',new \DateTimeZone($settings['timezone']));
            $events = [];
            if (!empty($settings['active'])) foreach ($calendar->upcoming($limit,$now) as $event) {
                $event['next_at']=$event['next']->format(DATE_ATOM);
                $event['last_at']=$event['last']->format(DATE_ATOM);
                $event['active_until']=$event['active_until']->format(DATE_ATOM);
                unset($event['next'],$event['last']);$events[]=$event;
            }
            return Response::data(['timezone'=>$settings['timezone'],'server_now'=>$now->format(DATE_ATOM),'active_window_seconds'=>\EventCalendar::ACTIVE_SECONDS,'events'=>$events]);
        });
    }
}
