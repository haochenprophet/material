<?php
declare(strict_types=1);

/** Carrier gateway abstraction: waybill, cancel, tracking, timeout fallback. */
final class CarrierGateway
{
    /** @var array<string,array{create:callable,cancel:callable,track:callable,healthy:bool}> */
    private array $adapters = [];

    public function register(string $name, callable $create, callable $cancel, callable $track, bool $healthy = true): void
    {
        if (trim($name) === '') { throw new InvalidArgumentException('承运商名称不能为空'); }
        $this->adapters[$name] = ['create' => $create, 'cancel' => $cancel, 'track' => $track, 'healthy' => $healthy];
    }

    public function createWaybill(string $carrier, array $order): array
    {
        $a = $this->adapter($carrier);
        if (($order['order_id'] ?? '') === '') { throw new InvalidArgumentException('订单非法'); }
        $r = ($a['create'])($order);
        if (!is_array($r) || ($r['waybill_no'] ?? '') === '') { throw new RuntimeException('承运商面单失败'); }
        return ['carrier' => $carrier, 'waybill_no' => (string) $r['waybill_no'], 'status' => 'created'];
    }

    public function cancel(string $carrier, string $waybillNo): array
    {
        $a = $this->adapter($carrier);
        if ($waybillNo === '') { throw new InvalidArgumentException('运单号非法'); }
        $r = ($a['cancel'])($waybillNo);
        return ['carrier' => $carrier, 'cancelled' => (bool) ($r['cancelled'] ?? false), 'reason' => (string) ($r['reason'] ?? '')];
    }

    public function track(string $carrier, string $waybillNo): array
    {
        $a = $this->adapter($carrier);
        if ($waybillNo === '') { throw new InvalidArgumentException('运单号非法'); }
        $r = ($a['track'])($waybillNo);
        if (!is_array($r) || !isset($r['status'])) { throw new RuntimeException('轨迹查询失败'); }
        return ['carrier' => $carrier, 'status' => (string) $r['status'], 'events' => (array) ($r['events'] ?? [])];
    }

    public function failover(string $primary, array $order): array
    {
        $names = array_keys($this->adapters);
        if ($primary !== '') { array_unshift($names, $primary); }
        foreach (array_unique($names) as $name) {
            if (($this->adapters[$name]['healthy'] ?? false) !== true) { continue; }
            try { return $this->createWaybill($name, $order) + ['fallback' => $name !== $primary]; } catch (Throwable) { continue; }
        }
        throw new RuntimeException('无可用承运商');
    }

    private function adapter(string $name): array
    {
        if (!isset($this->adapters[$name])) { throw new InvalidArgumentException('未知承运商'); }
        if ($this->adapters[$name]['healthy'] !== true) { throw new RuntimeException('承运商不可用'); }
        return $this->adapters[$name];
    }
}
