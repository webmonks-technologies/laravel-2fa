<?php

declare(strict_types=1);

namespace WebMonks\Laravel2FA\Events;

use Illuminate\Broadcasting\Channel;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PresenceChannel;
use Illuminate\Broadcasting\ShouldBroadcast;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;
use WebMonks\Laravel2FA\Models\AnalyticsEvent;

class AnalyticsEventRecorded implements ShouldBroadcastNow
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public AnalyticsEvent $event;

    /**
     * Create a new event instance.
     */
    public function __construct(AnalyticsEvent $event)
    {
        $this->event = $event;
    }

    /**
     * Get the channels the event should broadcast on.
     */
    public function broadcastOn(): array
    {
        $channels = [];

        // Global analytics channel
        $channels[] = new Channel('analytics');

        // Tenant-specific channel if tenant is available
        if ($this->event->tenant_id) {
            $channels[] = new Channel("analytics.tenant.{$this->event->tenant_id}");
        }

        // Admin dashboard channel (requires authentication)
        $channels[] = new PresenceChannel('analytics.dashboard');

        return $channels;
    }

    /**
     * Get the data to broadcast.
     */
    public function broadcastWith(): array
    {
        return [
            'id' => $this->event->id,
            'event_type' => $this->event->event_type,
            'auth_method' => $this->event->auth_method,
            'success' => $this->event->success,
            'user_id' => $this->event->user_id,
            'ip_address' => $this->maskIpAddress($this->event->ip_address),
            'country_code' => $this->event->country_code,
            'city' => $this->event->city,
            'device_type' => $this->event->device_type,
            'browser' => $this->event->browser,
            'risk_score' => $this->event->getRiskScore(),
            'timestamp' => $this->event->created_at->toISOString(),
            'formatted_time' => $this->event->created_at->diffForHumans(),
            'event_icon' => $this->event->getEventIcon(),
            'method_icon' => $this->event->getMethodIcon(),
        ];
    }

    /**
     * The event's broadcast name.
     */
    public function broadcastAs(): string
    {
        return 'event.recorded';
    }

    /**
     * Mask IP address for privacy.
     */
    protected function maskIpAddress(?string $ip): ?string
    {
        if (!$ip) return null;

        // Mask last octet for IPv4
        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
            return preg_replace('/\.\d+$/', '.xxx', $ip);
        }

        // Mask last segment for IPv6
        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6)) {
            return preg_replace('/:[^:]+$/', ':xxxx', $ip);
        }

        return $ip;
    }
}