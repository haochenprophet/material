<?php
declare(strict_types=1);

/**
 * 需求中心表单动作：CSRF 校验、身份校验、错误转 Flash，统一回跳。
 */
final class DemandCenterAction
{
    public static function handle(string $path): void
    {
        if (!Database::configured()) {
            Cui::flash('demand_error', '数据库未配置，需求中心暂不可写');
            header('Location: ' . Cui::url('/demands'));
            return;
        }
        $viewer = Auth::user();
        if ($viewer === null) {
            Cui::flash('demand_error', '请先登录后再发布或承接需求');
            header('Location: ' . Cui::url('/login'));
            return;
        }
        $token = $_POST['_csrf'] ?? '';
        if (!is_string($token) || !hash_equals(Cui::csrf(), $token)) {
            http_response_code(403);
            return;
        }
        $service = new DemandCenterService(new PdoDemandCenterRepository(Database::pdo()));
        $redirect = '/demands?tab=square';
        try {
            if ($path === '/demands/publish') {
                $result = $service->publish(self::publishInput(), $viewer);
                Cui::flash('demand_notice', $result['duplicate'] ? '相同需求已存在，已为你打开原需求' : '需求已提交，平台审核通过后进入需求广场');
                $redirect = '/demands?tab=mine&rfq_no=' . rawurlencode((string) $result['rfq_no']);
            } elseif ($path === '/demands/review') {
                $rfqNo = strtoupper(trim((string) ($_POST['rfq_no'] ?? '')));
                $decision = (string) ($_POST['decision'] ?? '');
                $note = (string) ($_POST['note'] ?? '');
                $result = $service->review($rfqNo, $decision, $note, $viewer, isset($_POST['override']));
                Cui::flash('demand_notice', '审核已记录：' . (DemandCenterService::REVIEW_LABELS[(string) $result['review_status']] ?? (string) $result['review_status']));
                $redirect = '/demands?tab=review&rfq_no=' . rawurlencode($rfqNo);
            } elseif ($path === '/demands/claim') {
                $rfqNo = strtoupper(trim((string) ($_POST['rfq_no'] ?? '')));
                $result = $service->claim($rfqNo, (string) ($_POST['message'] ?? ''), $viewer);
                $msg = $result['duplicate'] ? '你已承接该需求' : '已承接需求，可继续提交报价';
                if (!empty($result['deposit']['amount']) && (string) ($result['deposit']['status'] ?? '') === 'pending') {
                    $msg .= '；需缴纳保证金 ¥' . number_format((float) $result['deposit']['amount'], 2) . '，平台确认后可报价';
                }
                Cui::flash('demand_notice', $msg);
                $redirect = '/demands?tab=square&rfq_no=' . rawurlencode($rfqNo);
            } elseif ($path === '/demands/quote') {
                $rfqNo = strtoupper(trim((string) ($_POST['rfq_no'] ?? '')));
                $service->quote($rfqNo, self::quoteInput(), $viewer);
                Cui::flash('demand_notice', '报价已提交，等待买家比价与确认');
                $redirect = '/demands?tab=square&rfq_no=' . rawurlencode($rfqNo);
            } elseif ($path === '/demands/close') {
                $rfqNo = strtoupper(trim((string) ($_POST['rfq_no'] ?? '')));
                $service->close($rfqNo, (string) ($_POST['reason'] ?? ''), $viewer);
                Cui::flash('demand_notice', '需求已关闭，供应商将无法继续承接');
                $redirect = '/demands?tab=mine&rfq_no=' . rawurlencode($rfqNo);
            } elseif ($path === '/demands/deposit') {
                $rfqNo = strtoupper(trim((string) ($_POST['rfq_no'] ?? '')));
                $supplierId = (int) ($_POST['supplier_id'] ?? 0);
                $service->confirmDeposit($rfqNo, $supplierId, $viewer, (string) ($_POST['note'] ?? ''));
                Cui::flash('demand_notice', '保证金已确认，供应商现在可以报价');
                $redirect = '/demands?tab=review&rfq_no=' . rawurlencode($rfqNo);
            } elseif ($path === '/demands/feedback') {
                $rfqNo = strtoupper(trim((string) ($_POST['rfq_no'] ?? '')));
                $service->feedback($rfqNo, (int) ($_POST['rating'] ?? 0), (string) ($_POST['comment'] ?? ''), $viewer);
                Cui::flash('demand_notice', '复盘评分已提交');
                $redirect = '/demands?tab=square&rfq_no=' . rawurlencode($rfqNo);
            } elseif ($path === '/demands/contract') {
                $rfqNo = strtoupper(trim((string) ($_POST['rfq_no'] ?? '')));
                $quoteNo = strtoupper(trim((string) ($_POST['quote_no'] ?? '')));
                $result = $service->createContract($rfqNo, $quoteNo, $viewer);
                Cui::flash('demand_notice', '合同草稿已生成：' . (string) ($result['contract']['contract_no'] ?? ''));
                $redirect = '/demands?tab=mine&rfq_no=' . rawurlencode($rfqNo);
            } else {
                throw new InvalidArgumentException('未知需求动作');
            }
        } catch (Throwable $e) {
            Cui::flash('demand_error', UserError::message($e, '需求操作失败'));
            $redirect = '/demands' . (str_starts_with($path, '/demands/review') ? '?tab=review' : '?tab=mine');
        }
        header('Location: ' . Cui::url($redirect));
    }

    /** @return array<string,mixed> */
    private static function publishInput(): array
    {
        $lines = [];
        $parts = $_POST['material_part'] ?? [];
        if (is_array($parts)) {
            foreach ($parts as $index => $part) {
                $part = trim((string) $part);
                if ($part === '') { continue; }
                $lines[] = [
                    'line_no' => count($lines) + 1,
                    'material_part' => $part,
                    'material_name' => (string) ($_POST['material_name'][$index] ?? ''),
                    'quantity' => (float) ($_POST['quantity'][$index] ?? 0),
                    'unit' => (string) ($_POST['unit'][$index] ?? 'pcs'),
                    'target_price' => (float) ($_POST['target_price'][$index] ?? 0),
                    'need_date' => (string) ($_POST['need_date'][$index] ?? ''),
                    'note' => (string) ($_POST['line_note'][$index] ?? ''),
                ];
            }
        }
        return [
            'title' => (string) ($_POST['title'] ?? ''),
            'category_key' => (string) ($_POST['category_key'] ?? ''),
            'deadline' => (string) ($_POST['deadline'] ?? ''),
            'package_price' => (float) ($_POST['package_price'] ?? 0),
            'currency' => (string) ($_POST['currency'] ?? 'CNY'),
            'spec' => (string) ($_POST['spec'] ?? ''),
            'quality_requirements' => (string) ($_POST['quality_requirements'] ?? ''),
            'datasheet_file_key' => (string) ($_POST['datasheet_file_key'] ?? ''),
            'note' => (string) ($_POST['note'] ?? ''),
            'lines' => $lines,
        ];
    }

    /** @return array<string,mixed> */
    private static function quoteInput(): array
    {
        $input = $_POST;
        $prices = $_POST['price'] ?? [];
        if (is_array($prices)) {
            foreach ($prices as $lineNo => $price) {
                $input['price_' . (int) $lineNo] = $price;
            }
        }
        return $input;
    }
}
