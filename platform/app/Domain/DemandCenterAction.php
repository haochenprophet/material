<?php
declare(strict_types=1);

/**
 * 需求中心表单动作：CSRF 校验、身份校验、错误转 Flash，统一回跳。
 */
final class DemandCenterAction
{
    public static function handle(string $path, string $method = 'POST'): void
    {
        $method = strtoupper($method);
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
        if ($method === 'POST') {
            $token = $_POST['_csrf'] ?? '';
            if (!is_string($token) || !hash_equals(Cui::csrf(), $token)) {
                http_response_code(403);
                return;
            }
        }
        $service = new DemandCenterService(new PdoDemandCenterRepository(Database::pdo()));
        $redirect = '/demands?tab=square';
        try {
            if ($path === '/demands/ai/parse') {
                $file = $_FILES['ai_file'] ?? null;
                if (is_array($file) && (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
                    $parsed = self::aiDocumentDraft($file, $service);
                    $_SESSION['demand_ai_parse'] = $parsed;
                    Cui::flash('demand_notice', '文档解析完成：' . (int) $parsed['groups'] . ' 条需求 / ' . (int) $parsed['rows'] . ' 行物料'
                        . ((array) $parsed['errors'] !== [] ? '，' . count((array) $parsed['errors']) . ' 行有误' : '')
                        . '，确认后可批量发布');
                    $redirect = '/demands?tab=mine#demand-ai';
                } else {
                    $text = trim((string) ($_POST['text'] ?? ''));
                    $parsed = (new DemandAiParseService())->parse($text);
                    $parsed['source'] = 'text';
                    $_SESSION['demand_ai_parse'] = $parsed;
                    Cui::flash('demand_notice', 'AI 解析完成：识别 ' . count((array) $parsed['lines']) . ' 行，置信度 ' . (int) $parsed['confidence'] . '%，请确认后发布');
                    $redirect = '/demands?tab=mine#demand-ai';
                }
            } elseif ($path === '/demands/ai/publish') {
                $parsed = $_SESSION['demand_ai_parse'] ?? null;
                if (!is_array($parsed) || (array) ($parsed['lines'] ?? []) === []) { throw new RuntimeException('没有可发布的 AI 解析结果'); }
                if ((string) ($parsed['source'] ?? '') === 'document') {
                    throw new RuntimeException('文档草稿包含多条需求，请使用“批量发布”，或丢弃后重新解析');
                }
                $input = [
                    'title' => (string) ($parsed['title'] ?? 'AI 采购需求'),
                    'category_key' => (string) ($parsed['category_key'] ?? ''),
                    'spec' => 'AI 解析草稿，请审核确认',
                    'delivery_place' => '',
                    'deadline' => (string) ($parsed['deadline'] ?? ''),
                    'package_price' => 0,
                    'lines' => (array) $parsed['lines'],
                ];
                $result = $service->publish($input, $viewer);
                unset($_SESSION['demand_ai_parse']);
                Cui::flash('demand_notice', 'AI 解析结果已提交需求：' . (string) $result['rfq_no']);
                $redirect = '/demands?tab=mine&rfq_no=' . rawurlencode((string) $result['rfq_no']);
            } elseif ($path === '/demands/ai/publish-batch') {
                $parsed = $_SESSION['demand_ai_parse'] ?? null;
                if (!is_array($parsed) || (string) ($parsed['source'] ?? '') !== 'document') {
                    throw new RuntimeException('没有可批量发布的文档草稿，请先在 AI 需求解析中上传需求文档');
                }
                $csv = base64_decode((string) ($parsed['csv_b64'] ?? ''), true) ?: '';
                if (trim($csv) === '') { throw new RuntimeException('文档草稿已过期，请重新上传需求文档'); }
                $filename = (string) ($parsed['filename'] ?? 'AI 文档需求');
                $result = (new DemandImportService($service, Database::pdo()))->import($csv, $viewer, $filename);
                unset($_SESSION['demand_ai_parse']);
                $batchNo = (int) ($result['batch_id'] ?? 0);
                Cui::flash('demand_import_result', json_encode($result, JSON_UNESCAPED_UNICODE));
                Cui::flash('demand_notice', !empty($result['idempotent'])
                    ? '检测到同一份文档已发布过，已打开批次 #' . $batchNo . '，未重复创建需求'
                    : '批量发布完成：新增 ' . (int) $result['created'] . ' 条需求，重复 ' . (int) $result['duplicates'] . ' 条，失败 ' . (int) $result['failed'] . ' 条'
                        . ($batchNo > 0 ? '，批次 #' . $batchNo . ' 可回滚' : ''));
                $redirect = '/demands?tab=mine' . ($batchNo > 0 ? '&batch_id=' . $batchNo . '#import-batch' : '#demand-ai');
            } elseif ($path === '/demands/ai/discard') {
                unset($_SESSION['demand_ai_parse']);
                Cui::flash('demand_notice', '已丢弃 AI 解析结果');
                $redirect = '/demands?tab=mine';
            } elseif ($path === '/demands/publish') {
                $result = $service->publish(self::publishInput(), $viewer);                Cui::flash('demand_notice', $result['duplicate'] ? '相同需求已存在，已为你打开原需求' : '需求已提交，平台审核通过后进入需求广场');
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
            } elseif ($path === '/demands/template') {
                $rfqNo = strtoupper(trim((string) ($_POST['rfq_no'] ?? '')));
                $name = (string) ($_POST['name'] ?? '');
                $result = $service->saveTemplateFromDemand($rfqNo, $name, $viewer);
                Cui::flash('demand_notice', '已保存为需求模板：' . (string) ($result['name'] ?? ''));
                $redirect = '/demands?tab=mine&rfq_no=' . rawurlencode($rfqNo);
            } elseif ($path === '/demands/negotiate/counter') {
                $rfqNo = strtoupper(trim((string) ($_POST['rfq_no'] ?? '')));
                $quoteNo = strtoupper(trim((string) ($_POST['quote_no'] ?? '')));
                $service->counterOffer($rfqNo, $quoteNo, (float) ($_POST['amount'] ?? 0), (string) ($_POST['message'] ?? ''), $viewer);
                Cui::flash('demand_notice', '还价已提交，等待供应商响应');
                $redirect = '/demands?tab=mine&rfq_no=' . rawurlencode($rfqNo);
            } elseif ($path === '/demands/negotiate/respond') {
                $rfqNo = strtoupper(trim((string) ($_POST['rfq_no'] ?? '')));
                $quoteNo = strtoupper(trim((string) ($_POST['quote_no'] ?? '')));
                $service->respondOffer($rfqNo, $quoteNo, (string) ($_POST['decision'] ?? 'decline'), (float) ($_POST['amount'] ?? 0), (string) ($_POST['message'] ?? ''), $viewer);
                Cui::flash('demand_notice', '议价响应已提交');
                $redirect = '/demands?tab=square&rfq_no=' . rawurlencode($rfqNo);
            } elseif ($path === '/demands/deposit/pay') {
                $rfqNo = strtoupper(trim((string) ($_POST['rfq_no'] ?? '')));
                $supplierId = (int) ($viewer['id'] ?? 0);
                $result = (new DemandDepositPaymentService(Database::pdo()))->pay($rfqNo, $supplierId, $supplierId, (string) ($_POST['channel'] ?? 'sandbox'));
                Cui::flash('demand_notice', '保证金支付成功，已确认可报价');
                $redirect = '/demands?tab=square&rfq_no=' . rawurlencode($rfqNo);
            } elseif ($path === '/demands/deposit/refund') {
                $rfqNo = strtoupper(trim((string) ($_POST['rfq_no'] ?? '')));
                $supplierId = (int) ($_POST['supplier_id'] ?? 0);
                $result = (new DemandDepositPaymentService(Database::pdo()))->refund($rfqNo, $supplierId, (int) ($viewer['id'] ?? 0));
                Cui::flash('demand_notice', '保证金已退款');
                $redirect = '/demands?tab=mine&rfq_no=' . rawurlencode($rfqNo);
            } elseif ($path === '/demands/notifications/read') {
                $id = (int) ($_POST['id'] ?? 0);
                $service->markNotificationRead($id, (int) ($viewer['id'] ?? 0), (string) ($viewer['role'] ?? ''));
                $redirect = '/demands/notifications';
            } elseif ($path === '/demands/notifications/read-all') {
                $service->markAllNotificationsRead((int) ($viewer['id'] ?? 0), (string) ($viewer['role'] ?? ''));
                Cui::flash('demand_notice', '通知已全部标记已读');
                $redirect = '/demands/notifications';
            } elseif ($path === '/demands/notifications/prefs') {
                $service->saveNotificationPreferences((int) ($viewer['id'] ?? 0), [
                    'email' => (string) ($_POST['email'] ?? ''), 'phone' => (string) ($_POST['phone'] ?? ''),
                    'im_webhook' => (string) ($_POST['im_webhook'] ?? ''),
                    'email_enabled' => isset($_POST['email_enabled']), 'sms_enabled' => isset($_POST['sms_enabled']),
                    'im_enabled' => isset($_POST['im_enabled']),
                ]);
                Cui::flash('demand_notice', '通知偏好已保存');
                $redirect = '/demands/notifications';
            } elseif ($path === '/demands/finance/sync') {
                $service->financeDashboard((int) ($viewer['id'] ?? 0), (string) ($viewer['role'] ?? '') === 'admin');
                Cui::flash('demand_notice', '需求财务数据已同步');
                $redirect = '/demands/finance';
            } elseif ($path === '/demands/billing/issue') {
                (new DemandBillingService(Database::pdo()))->issue((string) ($_POST['bill_no'] ?? ''), $viewer);
                Cui::flash('demand_notice', '账单已开票（应收已确认）');
                $redirect = '/demands/finance';
            } elseif ($path === '/demands/billing/invoice') {
                (new DemandBillingService(Database::pdo()))->registerInvoice((string) ($_POST['bill_no'] ?? ''), (string) ($_POST['invoice_no'] ?? ''), (string) ($_POST['invoice_title'] ?? ''), (string) ($_POST['invoice_tax_no'] ?? ''), $viewer);
                Cui::flash('demand_notice', '发票已登记');
                $redirect = '/demands/finance';
            } elseif ($path === '/demands/billing/sync') {
                (new DemandBillingService(Database::pdo()))->syncPayments((string) ($_POST['bill_no'] ?? ''), $viewer);
                Cui::flash('demand_notice', '账单支付状态已同步');
                $redirect = '/demands/finance';
            } elseif ($path === '/demands/ar/receipt') {
                (new DemandArApService(Database::pdo()))->recordReceipt((string) ($_POST['bill_no'] ?? ''), (float) ($_POST['amount'] ?? 0), $viewer, (string) ($_POST['note'] ?? ''));
                Cui::flash('demand_notice', '应收收款已登记');
                $redirect = '/demands/finance';
            } elseif ($path === '/demands/ar/refund') {
                (new DemandArApService(Database::pdo()))->recordReceivableAdjustment((string) ($_POST['bill_no'] ?? ''), (float) ($_POST['amount'] ?? 0), (string) ($_POST['type'] ?? 'refund'), $viewer, (string) ($_POST['note'] ?? ''));
                Cui::flash('demand_notice', '应收冲账已登记');
                $redirect = '/demands/finance';
            } elseif ($path === '/demands/ap/pay') {
                (new DemandArApService(Database::pdo()))->payPayable((string) ($_POST['bill_no'] ?? ''), (float) ($_POST['amount'] ?? 0), $viewer, (string) ($_POST['note'] ?? ''));
                Cui::flash('demand_notice', '应付付款已登记');
                $redirect = '/demands/finance';
            } elseif ($path === '/demands/ar/remind') {
                (new DemandArApService(Database::pdo()))->remind((string) ($_POST['bill_no'] ?? ''), $viewer);
                Cui::flash('demand_notice', '逾期催收通知已发送');
                $redirect = '/demands/finance';
            } elseif ($path === '/demands/invoice/red') {
                (new DemandInvoiceService(Database::pdo()))->red((string) ($_POST['invoice_no'] ?? ''), (string) ($_POST['reason'] ?? ''), $viewer);
                Cui::flash('demand_notice', '发票已红冲');
                $redirect = '/demands/finance';
            } elseif ($path === '/demands/invoice/void') {
                (new DemandInvoiceService(Database::pdo()))->void((string) ($_POST['invoice_no'] ?? ''), (string) ($_POST['reason'] ?? ''), $viewer);
                Cui::flash('demand_notice', '发票已作废');
                $redirect = '/demands/finance';
            } elseif ($path === '/demands/billing/refund') {
                (new DemandInvoiceService(Database::pdo()))->refund((string) ($_POST['bill_no'] ?? ''), (float) ($_POST['amount'] ?? 0), (string) ($_POST['reason'] ?? ''), $viewer);
                Cui::flash('demand_notice', '账单部分退款已登记');
                $redirect = '/demands/finance';
            } elseif ($path === '/demands/payment/allocate') {
                (new DemandPaymentAllocationService(Database::pdo()))->syncBuyer((int) ($viewer['id'] ?? 0));
                Cui::flash('demand_notice', '支付核销已同步');
                $redirect = '/demands/finance';
            } elseif ($path === '/demands/gl/close') {
                $period = (string) ($_POST['period'] ?? date('Y-m'));
                $result = (new DemandGlService(Database::pdo()))->closePeriod($period, $viewer);
                Cui::flash('demand_notice', ($result['closed'] ?? false) ? '期间 ' . $period . ' 已结账' : '期间已结账或无需重复结账');
                $redirect = '/demands/finance';
            } elseif ($path === '/demands/gl/reopen') {
                $period = (string) ($_POST['period'] ?? date('Y-m'));
                $result = (new DemandGlService(Database::pdo()))->requestReopen($period, (string) ($_POST['reason'] ?? ''), $viewer);
                Cui::flash('demand_notice', '反结账申请已提交，等待管理员审批');
                $redirect = '/demands/finance';
            } elseif ($path === '/demands/gl/reopen/decide') {
                $requestId = (int) ($_POST['request_id'] ?? 0);
                $result = (new DemandGlService(Database::pdo()))->decideReopen($requestId, (string) ($_POST['decision'] ?? '') === 'approve', $viewer);
                Cui::flash('demand_notice', '反结账申请已' . ($result['status'] === 'approved' ? '通过' : '驳回'));
                $redirect = '/demands/finance';
            } elseif ($path === '/demands/automation/run') {
                $result = (new DemandAutomationScheduler(Database::pdo()))->run('ui', true, null, (int) ($viewer['id'] ?? 0));
                $out = $result['result'] ?? [];
                Cui::flash('demand_notice', '自动化 ' . $result['run_no'] . ' 完成：冻结买家 ' . (int) ($out['credit_freeze']['frozen'] ?? 0) . '，匹配流水 ' . (int) ($out['bank_reconcile']['matched'] ?? 0) . '，催收任务 ' . (int) ($out['collection']['created'] ?? 0) . '，结算草稿 ' . count((array) ($out['settlement_automation']['created'] ?? [])) . '，资质提醒 ' . (int) (($out['supplier_qualification_alerts']['expired'] ?? 0) + ($out['supplier_qualification_alerts']['near'] ?? 0)) . '，质检异常 ' . (int) ($out['quality_failure_alerts']['count'] ?? 0));
                $redirect = '/demands/finance';
            } elseif ($path === '/demands/automation/retry') {
                $result = (new DemandAutomationScheduler(Database::pdo()))->retry((string) ($_POST['run_no'] ?? ''), (int) ($viewer['id'] ?? 0));
                Cui::flash('demand_notice', '自动化重试 ' . $result['run_no'] . '：' . $result['status']);
                $redirect = '/demands/finance';
            } elseif ($path === '/demands/collection/run') {
                $result = (new DemandCollectionService(Database::pdo()))->scan(true);
                Cui::flash('demand_notice', '催收扫描完成：新建 ' . (int) $result['created'] . '，更新 ' . (int) $result['updated'] . '，通知 ' . (int) $result['notified']);
                $redirect = '/demands/finance';
            } elseif ($path === '/demands/collection/status') {
                (new DemandCollectionService(Database::pdo()))->updateStatus((int) ($_POST['task_id'] ?? 0), (string) ($_POST['status'] ?? 'contacted'), (int) ($viewer['id'] ?? 0), (string) ($_POST['promise_date'] ?? '') ?: null, (string) ($_POST['note'] ?? ''));
                Cui::flash('demand_notice', '催收任务已更新');
                $redirect = '/demands/finance';
            } elseif ($path === '/demands/invoice/auto') {
                $result = (new DemandInvoiceAutomationService(Database::pdo()))->scan(true);
                Cui::flash('demand_notice', '自动开票完成：已开 ' . count($result['issued']) . '，阻塞 ' . (int) $result['blocked']);
                $redirect = '/demands/finance';
            } elseif ($path === '/demands/invoice/profile') {
                (new DemandInvoiceAutomationService(Database::pdo()))->saveProfile((string) ($_POST['bill_no'] ?? ''), (string) ($_POST['invoice_title'] ?? ''), (string) ($_POST['invoice_tax_no'] ?? ''), $viewer);
                Cui::flash('demand_notice', '开票资料已保存');
                $redirect = '/demands/finance';
            } elseif ($path === '/demands/settlement/create') {
                (new DemandSettlementService(Database::pdo()))->createFromBill((string) ($_POST['bill_no'] ?? ''), $viewer);
                Cui::flash('demand_notice', '需求结算单已生成');
                $redirect = '/demands/finance';
            } elseif ($path === '/demands/settlement/approve') {
                (new DemandSettlementService(Database::pdo()))->approve((int) ($_POST['settlement_id'] ?? 0), $viewer);
                Cui::flash('demand_notice', '结算已复核');
                $redirect = '/demands/finance';
            } elseif ($path === '/demands/settlement/pay') {
                (new DemandSettlementService(Database::pdo()))->pay((int) ($_POST['settlement_id'] ?? 0), $viewer);
                Cui::flash('demand_notice', '结算已放款');
                $redirect = '/demands/finance';
            } elseif ($path === '/demands/bank/assign') {
                (new DemandBankReconcileService(Database::pdo()))->assignException((int) ($_POST['exception_id'] ?? 0), (int) ($viewer['id'] ?? 0));
                Cui::flash('demand_notice', '差异已分派');
                $redirect = '/demands/finance';
            } elseif ($path === '/demands/bank/assign-all') {
                $count = (new DemandBankReconcileService(Database::pdo()))->assignAllOpen((int) ($viewer['id'] ?? 0));
                Cui::flash('demand_notice', '已把 ' . $count . ' 条差异转给我');
                $redirect = '/demands/finance';
            } elseif ($path === '/demands/bank/resolve') {
                (new DemandBankReconcileService(Database::pdo()))->resolveException((int) ($_POST['exception_id'] ?? 0), (string) ($_POST['resolution'] ?? ''), $viewer);
                Cui::flash('demand_notice', '差异已处理');
                $redirect = '/demands/finance';
            } elseif ($path === '/demands/bad-debt/post') {
                (new DemandBadDebtService(Database::pdo()))->post((string) ($_POST['period'] ?? date('Y-m')), (int) ($_POST['buyer_id'] ?? 0), $viewer);
                Cui::flash('demand_notice', '坏账准备已计提');
                $redirect = '/demands/finance';
            } elseif ($path === '/demands/bad-debt/reverse') {
                (new DemandBadDebtService(Database::pdo()))->reverse((int) ($_POST['provision_id'] ?? 0), $viewer);
                Cui::flash('demand_notice', '坏账准备已冲回');
                $redirect = '/demands/finance';
            } elseif ($path === '/demands/pay/create') {
                $result = (new MockPaymentGatewayService(Database::pdo()))->createForBillWithRouting((string) ($_POST['bill_no'] ?? ''), (string) ($_POST['provider'] ?? 'auto'), $viewer);
                $outTradeNo = (string) ($result['out_trade_no'] ?? '');
                Cui::flash('demand_notice', '模拟收银台已创建：' . (string) ($result['provider'] ?? '') . (!empty($result['routed']) ? '（智能路由）' : ''));
                $redirect = '/demands/finance?pay_txn=' . rawurlencode($outTradeNo);
            } elseif ($path === '/demands/pay/simulate') {
                $result = (new MockPaymentGatewayService(Database::pdo()))->simulate((string) ($_POST['out_trade_no'] ?? ''), (string) ($_POST['success'] ?? '1') === '1');
                Cui::flash('demand_notice', '模拟支付结果：' . (string) ($result['status'] ?? ''));
                $redirect = '/demands/finance?pay_txn=' . rawurlencode((string) ($result['out_trade_no'] ?? ''));
            } elseif ($path === '/demands/pay/refund') {
                (new MockPaymentGatewayService(Database::pdo()))->refund((string) ($_POST['out_trade_no'] ?? ''), (float) ($_POST['amount'] ?? 0), (string) ($_POST['reason'] ?? ''), $viewer);
                Cui::flash('demand_notice', '模拟退款已完成');
                $redirect = '/demands/finance';
            } elseif ($path === '/demands/award') {
                $rfqNo = strtoupper(trim((string) ($_POST['rfq_no'] ?? '')));
                $quoteNo = strtoupper(trim((string) ($_POST['quote_no'] ?? '')));
                $result = (new DemandAwardService(Database::pdo()))->award($rfqNo, $quoteNo, $viewer);
                Cui::flash('demand_notice', '授标完成：合同 ' . (string) ($result['contract']['contract_no'] ?? '') . '，订单 ' . (string) ($result['order']['order_no'] ?? ''));
                $redirect = '/demands?tab=mine&rfq_no=' . rawurlencode($rfqNo);
            } elseif ($path === '/demands/award/split') {
                $rfqNo = strtoupper(trim((string) ($_POST['rfq_no'] ?? '')));
                $raw = $_POST['award'] ?? [];
                $lineAwards = [];
                if (is_array($raw)) { foreach ($raw as $lineNo => $quoteNo) { $lineAwards[(int) $lineNo] = strtoupper(trim((string) $quoteNo)); } }
                $result = (new DemandSplitAwardService(Database::pdo()))->award($rfqNo, $lineAwards, $viewer);
                Cui::flash('demand_notice', '拆单授标完成：' . $result['groups'] . ' 个供应商，合同 ' . implode('、', $result['contracts']));
                $redirect = '/demands?tab=mine&rfq_no=' . rawurlencode($rfqNo);
            } elseif ($path === '/demands/recommend/click') {
                $rfqNo = strtoupper(trim((string) ($_POST['rfq_no'] ?? '')));
                $supplierId = (int) ($_POST['supplier_id'] ?? 0);
                $service->recordRecommendationClick($rfqNo, $supplierId, $viewer);
                Cui::flash('demand_notice', '已记录你对推荐供应商的关注，平台会持续优化匹配');
                $redirect = '/demands?tab=square&rfq_no=' . rawurlencode($rfqNo) . '#demand-detail';
            } elseif ($path === '/demands/import/async' && $method === 'POST') {
                [$csv, $filename] = self::importCsvInput();
                if (trim($csv) === '') { throw new InvalidArgumentException('没有可入队的导入内容'); }
                $jobIds = (new DemandImportJobService(Database::pdo(), $service))->enqueueChunks($csv, $viewer, $filename, [], !empty($_POST['draft']));
                $jobId = (int) ($jobIds[0] ?? 0);
                Cui::flash('demand_notice', count($jobIds) > 1
                    ? '需求文档超过 2000 行，已拆分为 ' . count($jobIds) . ' 个后台导入任务：#' . implode('、#', $jobIds)
                    : '需求文档已进入后台导入队列 #' . $jobId . '，可等待 worker 或点击“立即处理”');
                $redirect = '/demands?tab=mine&job_id=' . $jobId . '#import-job';
            } elseif ($path === '/demands/import/job/cancel' && $method === 'POST') {
                $jobId = (int) ($_POST['job_id'] ?? 0);
                try {
                    (new DemandImportJobService(Database::pdo(), $service))->cancel($jobId, (int) ($viewer['id'] ?? 0));
                    Cui::flash('demand_notice', '导入任务 #' . $jobId . ' 已取消');
                } catch (Throwable $e) {
                    Cui::flash('demand_error', UserError::message($e, '取消失败'));
                }
                $redirect = '/demands/import/jobs';
            } elseif ($path === '/demands/import/job/retry' && $method === 'POST') {
                $jobId = (int) ($_POST['job_id'] ?? 0);
                try {
                    (new DemandImportJobService(Database::pdo(), $service))->retry($jobId, (int) ($viewer['id'] ?? 0));
                    Cui::flash('demand_notice', '导入任务 #' . $jobId . ' 已重新入队');
                } catch (Throwable $e) {
                    Cui::flash('demand_error', UserError::message($e, '重试失败'));
                }
                $redirect = '/demands/import/jobs';
            } elseif ($path === '/demands/import/job/run' && $method === 'POST') {
                $jobId = (int) ($_POST['job_id'] ?? 0);
                $result = (new DemandImportJobService(Database::pdo(), $service))->run($jobId, (int) ($viewer['id'] ?? 0));
                $batchId = (int) ($result['result']['batch_id'] ?? 0);
                Cui::flash('demand_notice', ($result['status'] ?? '') === 'done'
                    ? '后台导入完成：批次 #' . $batchId . '，新增 ' . (int) ($result['result']['created'] ?? 0) . ' 条'
                    : '后台导入状态：' . (string) ($result['status'] ?? 'unknown') . ((string) ($result['error'] ?? '') !== '' ? '，' . (string) $result['error'] : ''));
                $redirect = '/demands?tab=mine&job_id=' . $jobId . ($batchId > 0 ? '&batch_id=' . $batchId . '#import-batch' : '#import-job');
            } elseif ($path === '/demands/draft/submit-batch' && $method === 'POST') {
                $batchId = (int) ($_POST['batch_id'] ?? 0);
                $batch = (new DemandImportService($service, Database::pdo()))->batch($batchId, $viewer);
                $rfqNos = [];
                foreach ((array) ($batch['items'] ?? []) as $item) {
                    if ((string) ($item['review_status'] ?? '') === 'draft') { $rfqNos[] = (string) ($item['rfq_no'] ?? ''); }
                }
                $result = $service->submitDraftBatch($rfqNos, $viewer);
                Cui::flash('demand_notice', '批量提交草稿：成功 ' . (int) $result['submitted'] . ' 条' . ($result['errors'] !== [] ? '，失败 ' . count($result['errors']) . ' 条' : ''));
                $redirect = '/demands?tab=mine&batch_id=' . $batchId . '#import-batch';
            } elseif ($path === '/demands/draft/submit' && $method === 'POST') {
                $profile = $service->submitDraft((string) ($_POST['rfq_no'] ?? ''), $viewer);
                Cui::flash('demand_notice', '需求草稿已提交平台审核：' . (string) ($profile['rfq_no'] ?? ''));
                $redirect = '/demands?tab=mine&rfq_no=' . rawurlencode((string) ($_POST['rfq_no'] ?? ''));
            } elseif ($path === '/demands/lines-export' && $method === 'GET') {
                $rfqNo = strtoupper(trim((string) ($_GET['rfq_no'] ?? '')));
                if ($rfqNo === '') { throw new InvalidArgumentException('缺少需求编号'); }
                $model = $service->pageData($viewer, ['rfq_no' => $rfqNo]);
                $detail = $model['detail'] ?? null;
                if (!is_array($detail)) { throw new InvalidArgumentException('需求不存在或无权限查看'); }
                $csv = (new DemandLineExportService())->csv((array) ($detail['lines'] ?? []));
                header('Content-Type: text/csv; charset=UTF-8');
                header('Content-Disposition: attachment; filename="demand-lines-' . preg_replace('/[^A-Za-z0-9_-]/', '', $rfqNo) . '.csv"');
                header('Content-Length: ' . strlen($csv));
                echo $csv;
                RndExportAudit::log('csv', count((array) ($detail['lines'] ?? [])), 'demand_lines');
                return;
            } elseif ($path === '/demands/import/errors' || $path === '/demands/import/errors/preview') {
                $errors = [];
                $filename = 'demand-import-errors.csv';
                if ($path === '/demands/import/errors/preview') {
                    $preview = $_SESSION['demand_import_preview'] ?? null;
                    if (!is_array($preview)) { throw new InvalidArgumentException('预览已过期，请重新上传需求文档'); }
                    $errors = array_values((array) ($preview['errors'] ?? []));
                } else {
                    $batchId = (int) ($_GET['batch_id'] ?? 0);
                    $stmt = Database::pdo()->prepare('SELECT id,errors_json FROM sc_demand_import_batch WHERE id=? AND owner_id=?');
                    $stmt->execute([$batchId, (int) ($viewer['id'] ?? 0)]);
                    $batch = $stmt->fetch(PDO::FETCH_ASSOC);
                    if (!is_array($batch)) { throw new InvalidArgumentException('导入批次不存在'); }
                    $decoded = json_decode((string) ($batch['errors_json'] ?? '[]'), true);
                    $errors = is_array($decoded) ? array_values($decoded) : [];
                    $filename = 'demand-import-errors-' . $batchId . '.csv';
                }
                $csv = (new DemandImportErrorExportService())->csv($errors);
                header('Content-Type: text/csv; charset=UTF-8');
                header('Content-Disposition: attachment; filename="' . $filename . '"');
                header('Content-Length: ' . strlen($csv));
                echo $csv;
                RndExportAudit::log('csv', count($errors), 'demand_import_errors');
                return;
            } elseif ($path === '/demands/import/mapping/save' || $path === '/demands/import/mapping/apply') {
                $preview = $_SESSION['demand_import_preview'] ?? null;
                if (!is_array($preview)) { throw new InvalidArgumentException('预览已过期，请重新上传需求文档'); }
                $csv = base64_decode((string) ($preview['csv_b64'] ?? ''), true) ?: '';
                if (trim($csv) === '') { throw new InvalidArgumentException('预览文件为空，请重新上传'); }
                $mappings = new DemandImportMappingService(Database::pdo());
                if ($path === '/demands/import/mapping/save') {
                    $mapping = [];
                    foreach ((array) ($_POST['mapping'] ?? []) as $field => $index) { $mapping[(string) $field] = (int) $index; }
                    $saved = $mappings->save((int) ($viewer['id'] ?? 0), (string) ($_POST['mapping_name'] ?? ''), $mapping, (array) ($preview['headers'] ?? []));
                    Cui::flash('demand_notice', '列映射已保存：' . (string) ($saved['name'] ?? ''));
                    $mapping = (array) ($saved['mapping'] ?? $mapping);
                } else {
                    $saved = $mappings->find((int) ($viewer['id'] ?? 0), (int) ($_POST['mapping_id'] ?? 0));
                    if ($saved === null) { throw new InvalidArgumentException('映射配置不存在'); }
                    $mapping = (array) $saved['mapping'];
                    Cui::flash('demand_notice', '已应用映射：' . (string) $saved['name']);
                }
                $parsed = (new DemandImportService($service, Database::pdo()))->parse($csv, $mapping);
                $_SESSION['demand_import_preview'] = [
                    'csv_b64' => base64_encode($csv), 'filename' => (string) ($preview['filename'] ?? '导入文件'),
                    'rows' => $parsed['rows'], 'groups' => $parsed['groups'], 'errors' => $parsed['errors'],
                    'merged' => (int) ($parsed['merged'] ?? 0), 'headers' => $parsed['headers'] ?? [], 'mapping' => $mapping,
                    'draft' => !empty($preview['draft']),
                ];
                $redirect = '/demands?tab=mine#import';
            } elseif ($path === '/demands/import/mapping') {
                $preview = $_SESSION['demand_import_preview'] ?? null;
                if (!is_array($preview)) { throw new InvalidArgumentException('预览已过期，请重新上传需求文档'); }
                $csv = base64_decode((string) ($preview['csv_b64'] ?? ''), true) ?: '';
                if (trim($csv) === '') { throw new InvalidArgumentException('预览文件为空，请重新上传'); }
                $mapping = [];
                foreach ((array) ($_POST['mapping'] ?? []) as $field => $index) {
                    $mapping[(string) $field] = (int) $index;
                }
                $parsed = (new DemandImportService($service, Database::pdo()))->parse($csv, $mapping);
                $_SESSION['demand_import_preview'] = [
                    'csv_b64' => base64_encode($csv), 'filename' => (string) ($preview['filename'] ?? '导入文件'),
                    'rows' => $parsed['rows'], 'groups' => $parsed['groups'], 'errors' => $parsed['errors'],
                    'merged' => (int) ($parsed['merged'] ?? 0), 'headers' => $parsed['headers'] ?? [], 'mapping' => $mapping,
                    'draft' => !empty($preview['draft']),
                ];
                Cui::flash('demand_notice', '列映射完成：' . count($parsed['groups']) . ' 条需求，' . (int) $parsed['rows'] . ' 行物料，' . count($parsed['errors']) . ' 个错误');
                $redirect = '/demands?tab=mine#import';
            } elseif ($path === '/demands/import' || $path === '/demands/import/preview') {
                $importer = new DemandImportService($service, Database::pdo());
                if ($path === '/demands/import/preview') {
                    [$csv, $filename] = self::importCsvInput();
                    $parsed = $importer->parse($csv);
                    $_SESSION['demand_import_preview'] = [
                        'csv_b64' => base64_encode($csv), 'filename' => $filename,
                        'rows' => $parsed['rows'], 'groups' => $parsed['groups'], 'errors' => $parsed['errors'], 'merged' => (int) ($parsed['merged'] ?? 0),
                        'headers' => $parsed['headers'] ?? [], 'mapping' => [], 'draft' => !empty($_POST['draft']),
                    ];
                    Cui::flash('demand_notice', '预览完成：' . count($parsed['groups']) . ' 条需求，' . (int) $parsed['rows'] . ' 行物料，合并 ' . (int) ($parsed['merged'] ?? 0) . ' 行，' . count($parsed['errors']) . ' 个错误' . (!empty($_POST['draft']) ? '（将保存为草稿）' : ''));
                    $redirect = '/demands?tab=mine#import';
                } else {
                    $token = (string) ($_POST['preview_token'] ?? '');
                    $csv = ''; $filename = '预览确认导入'; $mapping = []; $draft = !empty($_POST['draft']);
                    if ($token !== '' && isset($_SESSION['demand_import_preview']) && is_array($_SESSION['demand_import_preview'])) {
                        $preview = $_SESSION['demand_import_preview'];
                        $csv = base64_decode((string) ($preview['csv_b64'] ?? ''), true) ?: '';
                        $filename = (string) ($preview['filename'] ?? $filename);
                        $mapping = (array) ($preview['mapping'] ?? []);
                        $draft = !empty($preview['draft']);
                    } else {
                        [$csv, $filename] = self::importCsvInput();
                    }
                    if (trim($csv) === '') { throw new InvalidArgumentException('请粘贴 CSV 或选择 CSV/XLSX 文件'); }
                    $result = $importer->import($csv, $viewer, $filename, $mapping, $draft);
                    unset($_SESSION['demand_import_preview']);
                    Cui::flash('demand_import_result', json_encode($result, JSON_UNESCAPED_UNICODE));
                    Cui::flash('demand_notice', !empty($result['idempotent'])
                        ? '检测到重复需求文档，已复用批次 #' . (int) ($result['batch_id'] ?? 0) . '，未重复创建需求'
                        : ($draft ? '草稿已保存：' . $result['created'] . ' 条需求，可在「我发布的」继续编辑并提交审核' : '批量导入完成：新增 ' . $result['created'] . ' 条，重复 ' . $result['duplicates'] . ' 条，合并 ' . (int) ($result['merged'] ?? 0) . ' 行，失败 ' . $result['failed'] . ' 条'));
                    $redirect = '/demands?tab=mine#import';
                }
            } elseif ($path === '/demands/import/batch/lines/preview') {
                $batchId = (int) ($_POST['batch_id'] ?? 0);
                $changes = self::batchLineChanges();
                $importer = new DemandImportService($service, Database::pdo());
                $preview = $importer->previewLines($batchId, $changes, $viewer);
                $_SESSION['demand_import_line_preview'] = ['batch_id' => $batchId, 'changes' => $changes, 'preview' => $preview];
                Cui::flash('demand_notice', '物料行差异预览：' . count($preview['diffs']) . ' 项变更');
                $redirect = '/demands?tab=mine&batch_id=' . $batchId . '#import-batch';
            } elseif ($path === '/demands/import/batch/lines/apply') {
                $batchId = (int) ($_POST['batch_id'] ?? 0);
                if (isset($_SESSION['demand_import_line_preview']) && (int) ($_SESSION['demand_import_line_preview']['batch_id'] ?? 0) === $batchId) {
                    $changes = (array) ($_SESSION['demand_import_line_preview']['changes'] ?? []);
                } else {
                    $changes = self::batchLineChanges();
                }
                $importer = new DemandImportService($service, Database::pdo());
                $result = $importer->applyLines($batchId, $changes, $viewer);
                unset($_SESSION['demand_import_line_preview']);
                Cui::flash('demand_notice', '物料行已更新 ' . $result['updated'] . ' 项，需求金额已重算');
                $redirect = '/demands?tab=mine&batch_id=' . $batchId . '#import-batch';
            } elseif ($path === '/demands/import/batch/preview') {
                $batchId = (int) ($_POST['batch_id'] ?? 0);
                $changes = self::batchItemChanges();
                $importer = new DemandImportService($service, Database::pdo());
                $preview = $importer->previewItems($batchId, $changes, $viewer);
                $_SESSION['demand_import_batch_preview'] = ['batch_id' => $batchId, 'changes' => $changes, 'preview' => $preview];
                Cui::flash('demand_notice', '差异预览：' . count($preview['diffs']) . ' 项变更，确认后写库');
                $redirect = '/demands?tab=mine&batch_id=' . $batchId . '#import-batch';
            } elseif ($path === '/demands/import/batch/apply') {
                $batchId = (int) ($_POST['batch_id'] ?? 0);
                if (isset($_SESSION['demand_import_batch_preview']) && (int) ($_SESSION['demand_import_batch_preview']['batch_id'] ?? 0) === $batchId) {
                    $changes = (array) ($_SESSION['demand_import_batch_preview']['changes'] ?? []);
                } else {
                    $changes = self::batchItemChanges();
                }
                $importer = new DemandImportService($service, Database::pdo());
                $result = $importer->applyItems($batchId, $changes, $viewer);
                unset($_SESSION['demand_import_batch_preview']);
                Cui::flash('demand_notice', '批次 #' . $batchId . ' 已更新 ' . $result['updated'] . ' 项');
                $redirect = '/demands?tab=mine&batch_id=' . $batchId . '#import-batch';
            } elseif ($path === '/demands/import/batch/update') {
                $batchId = (int) ($_POST['batch_id'] ?? 0);
                $importer = new DemandImportService($service, Database::pdo());
                $result = $importer->updateBatch($batchId, [
                    'title' => (string) ($_POST['title'] ?? ''), 'category_key' => (string) ($_POST['category_key'] ?? ''),
                    'deadline' => (string) ($_POST['deadline'] ?? ''),
                ], $viewer);
                Cui::flash('demand_notice', '批次 #' . $batchId . ' 批量更新 ' . $result['updated'] . ' 条，跳过 ' . $result['skipped'] . ' 条');
                $redirect = '/demands?tab=mine&batch_id=' . $batchId . '#import-batch';
            } elseif ($path === '/demands/import/rollback') {
                $batchId = (int) ($_POST['batch_id'] ?? 0);
                $importer = new DemandImportService($service, Database::pdo());
                $result = $importer->rollback($batchId, $viewer);
                Cui::flash('demand_notice', '批次 #' . $batchId . ' 已回滚 ' . $result['rolled_back'] . ' 条，跳过 ' . $result['skipped'] . ' 条');
                $redirect = '/demands?tab=mine#import';
            } else {
                throw new InvalidArgumentException('未知需求动作');
            }
        } catch (Throwable $e) {
            Cui::flash('demand_error', UserError::message($e, '需求操作失败'));
            $redirect = '/demands' . (str_starts_with($path, '/demands/review') ? '?tab=review' : '?tab=mine');
        }
        header('Location: ' . Cui::url($redirect));
    }

    /** @return array<string,array<int,array<string,string>>> */
    private static function batchLineChanges(): array
    {
        $changes = [];
        foreach (['material_part', 'material_name', 'quantity', 'unit', 'target_price', 'need_date'] as $field) {
            $values = $_POST['line_' . $field] ?? [];
            if (!is_array($values)) { continue; }
            foreach ($values as $rfqNo => $lineValues) {
                $rfqNo = strtoupper(trim((string) $rfqNo));
                if ($rfqNo === '' || !is_array($lineValues)) { continue; }
                foreach ($lineValues as $lineNo => $value) { $changes[$rfqNo][(int) $lineNo][$field] = trim((string) $value); }
            }
        }
        return $changes;
    }

    /** @return array<string,array<string,string>> */
    private static function batchItemChanges(): array
    {
        $changes = [];
        foreach (['title', 'category_key', 'deadline'] as $field) {
            $values = $_POST[$field] ?? [];
            if (!is_array($values)) { continue; }
            foreach ($values as $rfqNo => $value) {
                $rfqNo = strtoupper(trim((string) $rfqNo));
                if ($rfqNo === '') { continue; }
                $changes[$rfqNo][$field] = trim((string) $value);
            }
        }
        return $changes;
    }

    /** @return array{0:string,1:string} */
    private static function importCsvInput(): array    {
        $csv = (string) ($_POST['csv_text'] ?? '');
        $filename = '粘贴导入';
        $file = $_FILES['csv_file'] ?? null;
        if (is_array($file) && isset($file['name']) && is_array($file['name'])) {
            $names = (array) $file['name'];
            $tmpNames = (array) ($file['tmp_name'] ?? []);
            $errors = (array) ($file['error'] ?? []);
            $sizes = (array) ($file['size'] ?? []);
            $csvs = [];
            $usedNames = [];
            foreach ($names as $index => $name) {
                $error = (int) ($errors[$index] ?? UPLOAD_ERR_NO_FILE);
                if ($error === UPLOAD_ERR_NO_FILE) { continue; }
                if ($error !== UPLOAD_ERR_OK) { throw new RuntimeException('第 ' . ((int) $index + 1) . ' 个需求文档上传失败（错误码 ' . $error . '）'); }
                $size = (int) ($sizes[$index] ?? 0);
                if ($size > DemandDocumentReader::MAX_BYTES) { throw new RuntimeException('单个需求文档不能超过 ' . (int) (DemandDocumentReader::MAX_BYTES / 1024 / 1024) . 'MB'); }
                $tmp = (string) ($tmpNames[$index] ?? '');
                if ($tmp === '' || !is_uploaded_file($tmp)) { throw new RuntimeException('第 ' . ((int) $index + 1) . ' 个需求文档无效'); }
                $name = (string) $name;
                $csvs[] = (new DemandDocumentReader())->toCsv($tmp, $name);
                $usedNames[] = $name;
            }
            if ($csvs !== []) {
                $csv = count($csvs) === 1 ? $csvs[0] : DemandImportService::mergeCsvDocuments($csvs);
                $filename = (string) ($usedNames[0] ?? '导入文件') . (count($usedNames) > 1 ? ' 等 ' . count($usedNames) . ' 个文档' : '');
            }
        } elseif (is_array($file) && (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_OK) {
            $tmp = (string) ($file['tmp_name'] ?? '');
            $size = (int) ($file['size'] ?? 0);
            if ($size > DemandDocumentReader::MAX_BYTES) { throw new RuntimeException('需求文档不能超过 ' . (int) (DemandDocumentReader::MAX_BYTES / 1024 / 1024) . 'MB'); }
            if ($tmp !== '' && is_uploaded_file($tmp)) {
                $filename = (string) ($file['name'] ?? '导入文件');
                $csv = (new DemandDocumentReader())->toCsv($tmp, $filename);
            }
        }
        return [$csv, $filename];
    }

    /**
     * AI 需求解析：把上传的需求文档转成 AI 草稿（附带批量发布所需的 csv_b64）。
     * 只校验上传本身，文档读取/结构化交给 DemandAiDocumentImportService。
     * @param array{name?:string,type?:string,tmp_name?:string,error?:int,size?:int} $file
     * @return array<string,mixed>
     */
    private static function aiDocumentDraft(array $file, DemandCenterService $service): array
    {
        $error = (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE);
        if ($error === UPLOAD_ERR_INI_SIZE || $error === UPLOAD_ERR_FORM_SIZE) {
            throw new RuntimeException('文档超过服务器上传上限（php upload_max_filesize），请压缩或拆分后重试');
        }
        if ($error !== UPLOAD_ERR_OK) { throw new RuntimeException('文档上传失败（错误码 ' . $error . '），请重新选择文件'); }
        $size = (int) ($file['size'] ?? 0);
        if ($size <= 0) { throw new RuntimeException('上传的文档为空'); }
        if ($size > DemandDocumentReader::MAX_BYTES) { throw new RuntimeException('需求文档不能超过 ' . (int) (DemandDocumentReader::MAX_BYTES / 1024 / 1024) . 'MB'); }
        $tmp = (string) ($file['tmp_name'] ?? '');
        if ($tmp === '' || !is_uploaded_file($tmp)) { throw new RuntimeException('上传文件无效，请重新选择'); }
        $filename = mb_substr((string) ($file['name'] ?? '需求文档'), 0, 160);
        return (new DemandAiDocumentImportService($service, Database::pdo()))->fromPath($tmp, $filename);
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
