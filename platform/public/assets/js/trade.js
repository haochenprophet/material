/* 格物致知 · 交易域渐进增强（比价与选择 / 合同 / 订单 / 支付）
   从 app.js 拆分为按页增强脚本：控制首屏 app.js 体积，同时保留无脚本降级。 */
(function () {
  'use strict';
  var ui = window.CuiTradeUi;
  if (!ui) return;
  var ready = (ui && typeof ui.ready === 'function') ? ui.ready : function (fn) {
    if (document.readyState === 'loading') {
      document.addEventListener('DOMContentLoaded', fn);
    } else {
      fn();
    }
  };
  var initStatusTabs = ui.initStatusTabs, initCreateShortcut = ui.initCreateShortcut, initAsyncForms = ui.initAsyncForms;

  function initBuyerComparisons() {
    var root = document.querySelector('[data-comparisons]');
    if (!root) return;
    var live = document.querySelector('[data-comparison-live]');
    var tbody = root.querySelector('[data-comparison-body]');
    var table = root.querySelector('[data-comparison-table]');
    var more = root.querySelector('[data-comparison-more]');
    var moreFallback = root.querySelector('[data-comparison-more-fallback]');
    var refreshBtn = root.querySelector('[data-comparison-refresh]');
    var rowsEndpoint = root.getAttribute('data-comparison-rows-endpoint') || '/buyer/comparisons/rows.json';
    var summaryEndpoint = root.getAttribute('data-comparison-summary-endpoint') || '/buyer/comparisons/summary.json';
    var results = root.querySelector('[data-comparison-results]');
    var skeleton = root.querySelector('[data-comparison-skeleton]');

    function announce(message) {
      if (live) live.textContent = message;
    }

    function setBusy(on) {
      if (skeleton) skeleton.hidden = !on;
      if (results) results.setAttribute('aria-busy', on ? 'true' : 'false');
    }

    function appendRows(items) {
      if (!tbody) return;
      items.forEach(function (item) {
        var tr = document.createElement('tr');
        tr.setAttribute('data-comparison-row', '');
        tr.setAttribute('tabindex', '-1');
        tr.appendChild(codeCell('RFQ 编号', item.rfq_no || ''));
        tr.appendChild(cell('状态', item.status_label || ''));
        tr.appendChild(cell('模式', item.award_mode_label || ''));
        tr.appendChild(cell('有效报价', String(item.eligible_count || 0) + ' / ' + String(item.quote_count || 0)));
        tr.appendChild(cell('最优供应商', item.best_supplier_code || '—'));
        tr.appendChild(cell('最低总价', item.lowest_total_display || '¥0.00'));
        tr.appendChild(cell('授标金额', item.awarded_total_display || '¥0.00'));
        tr.appendChild(cell('节省', item.savings_display || '¥0.00'));
        tr.appendChild(cell('时间', item.created_at || ''));
        tr.appendChild(linkCell('操作', item.detail_url || '#', '查看'));
        tbody.appendChild(tr);
      });
      if (table) table.hidden = false;
    }

    if (more) {
      more.addEventListener('click', function () {
        var nextUrl = more.getAttribute('data-next-url') || '';
        var cursor = cursorOf(nextUrl);
        more.disabled = true;
        setBusy(true);
        announce('正在加载更多比价快照');
        fetch(rowsEndpoint + (cursor ? '?cursor=' + encodeURIComponent(cursor) : '?limit=20'), {
          headers: { Accept: 'application/json' },
          credentials: 'same-origin'
        })
          .then(function (response) { return response.json(); })
          .then(function (payload) {
            if (!payload || payload.ok !== true) throw new Error((payload && payload.error && payload.error.message) || '加载失败');
            var data = payload.data || {};
            appendRows(data.items || []);
            var next = data.next_cursor || '';
            setBusy(false);
            more.disabled = false;
            if (next) {
              var base = nextUrl.split('?')[0] || '/buyer/comparisons';
              more.setAttribute('data-next-url', base + '?cursor=' + encodeURIComponent(next));
              announce('已加载 ' + (data.items || []).length + ' 条快照，仍有更多');
            } else {
              more.hidden = true;
              announce('已加载全部比价快照');
            }
          })
          .catch(function (error) {
            setBusy(false);
            more.disabled = false;
            if (moreFallback) moreFallback.hidden = false;
            announce('加载更多失败：' + error.message + '（可点击无脚本链接重试）');
          });
      });
    }

    if (refreshBtn) {
      refreshBtn.addEventListener('click', function () {
        refreshBtn.disabled = true;
        announce('正在刷新比价汇总');
        fetch(summaryEndpoint, { headers: { Accept: 'application/json' }, credentials: 'same-origin' })
          .then(function (response) { return response.json(); })
          .then(function (payload) {
            if (!payload || payload.ok !== true) throw new Error((payload && payload.error && payload.error.message) || '刷新失败');
            var data = payload.data || {};
            (data.kpis || []).forEach(function (kpi) {
              var el = root.parentNode ? root.parentNode.querySelector('[data-kpi="' + kpi.key + '"] b') : null;
              if (el) el.textContent = kpi.value;
            });
            refreshBtn.disabled = false;
            announce('比价汇总已刷新');
          })
          .catch(function (error) {
            refreshBtn.disabled = false;
            announce('刷新汇总失败：' + error.message);
          });
      });
    }

    initStatusTabs('[data-comparison-status-tab]', '/buyer/comparisons');
    initAsyncForms('[data-comparison-actions] form', '[data-comparison-form-error]', live);

    document.addEventListener('keydown', function (e) {
      if (!root.isConnected || isTyping(e.target) || e.ctrlKey || e.metaKey || e.altKey) return;
      if (e.key === 'r') {
        var recompare = document.querySelector('[data-comparison-form="recompare"]');
        if (recompare) {
          e.preventDefault();
          recompare.requestSubmit ? recompare.requestSubmit() : recompare.submit();
        }
      } else if (e.key === 'a') {
        var award = document.querySelector('[data-comparison-form="award"]');
        if (award) {
          e.preventDefault();
          award.requestSubmit ? award.requestSubmit() : award.submit();
        }
      } else if (e.key === 'Escape' && document.querySelector('[data-comparison-detail]')) {
        e.preventDefault();
        window.location.href = '/buyer/comparisons';
      }
    });
  }

  function initContracts() {
    var root = document.querySelector('[data-contracts]');
    if (!root) return;
    var live = document.querySelector('[data-contract-live]');
    var tbody = root.querySelector('[data-contract-body]');
    var table = root.querySelector('[data-contract-table]');
    var more = root.querySelector('[data-contract-more]');
    var moreFallback = root.querySelector('[data-contract-more-fallback]');
    var refreshBtn = root.querySelector('[data-contract-refresh]');
    var rowsEndpoint = root.getAttribute('data-contract-rows-endpoint') || '/buyer/contracts/rows.json';
    var summaryEndpoint = root.getAttribute('data-contract-summary-endpoint') || '/buyer/contracts/summary.json';
    var results = root.querySelector('[data-contract-results]');
    var skeleton = root.querySelector('[data-contract-skeleton]');

    function announce(message) {
      if (live) live.textContent = message;
    }

    function setBusy(on) {
      if (skeleton) skeleton.hidden = !on;
      if (results) results.setAttribute('aria-busy', on ? 'true' : 'false');
    }

    function appendRows(items) {
      if (!tbody) return;
      items.forEach(function (item) {
        var tr = document.createElement('tr');
        tr.setAttribute('data-contract-row', '');
        tr.setAttribute('tabindex', '-1');
        tr.appendChild(codeCell('合同编号', item.contract_no || ''));
        tr.appendChild(linkCell('标题', item.detail_url || ('/buyer/contracts?contract_no=' + encodeURIComponent(item.contract_no || '')), item.title || ''));
        tr.appendChild(cell('供应商', item.seller_name || ''));
        tr.appendChild(cell('金额', item.amount_display || '¥0.00'));
        tr.appendChild(cell('状态', item.status_label || ''));
        tr.appendChild(cell('签署', item.sign_mode_label || ''));
        tr.appendChild(cell('来源', item.source_no || item.source_label || '—'));
        tr.appendChild(cell('有效期', (item.start_date || '') + ' ~ ' + (item.end_date || '')));
        tr.appendChild(linkCell('操作', item.detail_url || '#', '查看'));
        tbody.appendChild(tr);
      });
      if (table) table.hidden = false;
    }

    if (more) {
      more.addEventListener('click', function () {
        var nextUrl = more.getAttribute('data-next-url') || '';
        var cursor = cursorOf(nextUrl);
        more.disabled = true;
        setBusy(true);
        announce('正在加载更多合同');
        fetch(rowsEndpoint + (cursor ? '?cursor=' + encodeURIComponent(cursor) : '?limit=20'), {
          headers: { Accept: 'application/json' },
          credentials: 'same-origin'
        })
          .then(function (response) { return response.json(); })
          .then(function (payload) {
            if (!payload || payload.ok !== true) throw new Error((payload && payload.error && payload.error.message) || '加载失败');
            var data = payload.data || {};
            appendRows(data.items || []);
            var next = data.next_cursor || '';
            setBusy(false);
            more.disabled = false;
            if (next) {
              var base = nextUrl.split('?')[0] || '/buyer/contracts';
              more.setAttribute('data-next-url', base + '?cursor=' + encodeURIComponent(next));
              announce('已加载 ' + (data.items || []).length + ' 份合同，仍有更多');
            } else {
              more.hidden = true;
              announce('已加载全部合同');
            }
          })
          .catch(function (error) {
            setBusy(false);
            more.disabled = false;
            if (moreFallback) moreFallback.hidden = false;
            announce('加载更多失败：' + error.message + '（可点击无脚本链接重试）');
          });
      });
    }

    if (refreshBtn) {
      refreshBtn.addEventListener('click', function () {
        refreshBtn.disabled = true;
        announce('正在刷新合同汇总');
        fetch(summaryEndpoint, { headers: { Accept: 'application/json' }, credentials: 'same-origin' })
          .then(function (response) { return response.json(); })
          .then(function (payload) {
            if (!payload || payload.ok !== true) throw new Error((payload && payload.error && payload.error.message) || '刷新失败');
            var data = payload.data || {};
            (data.kpis || []).forEach(function (kpi) {
              var el = root.parentNode ? root.parentNode.querySelector('[data-kpi="' + kpi.key + '"] b') : null;
              if (el) el.textContent = kpi.value;
            });
            refreshBtn.disabled = false;
            announce('合同汇总已刷新');
          })
          .catch(function (error) {
            refreshBtn.disabled = false;
            announce('刷新合同汇总失败：' + error.message);
          });
      });
    }

    initStatusTabs('[data-contract-status-tab]', '/buyer/contracts');
    initCreateShortcut('[data-contract-create-form]');
    initAsyncForms('[data-contract-create-form], [data-contract-actions] form', '[data-contract-form-error]', live);

    document.addEventListener('keydown', function (e) {
      if (!root.isConnected || isTyping(e.target) || e.ctrlKey || e.metaKey || e.altKey) return;
      if (e.key === 's') {
        var submitSign = document.querySelector('[data-contract-form="submit_sign"]');
        if (submitSign) {
          e.preventDefault();
          submitSign.requestSubmit ? submitSign.requestSubmit() : submitSign.submit();
        }
      } else if (e.key === 'Escape' && document.querySelector('[data-contract-detail]')) {
        e.preventDefault();
        window.location.href = '/buyer/contracts';
      }
    });
  }

  function initOrders() {
    var root = document.querySelector('[data-orders]');
    if (!root) return;
    var live = document.querySelector('[data-order-live]');
    var tbody = root.querySelector('[data-order-body]');
    var table = root.querySelector('[data-order-table]');
    var more = root.querySelector('[data-order-more]');
    var moreFallback = root.querySelector('[data-order-more-fallback]');
    var refreshBtn = root.querySelector('[data-order-refresh]');
    var rowsEndpoint = root.getAttribute('data-order-rows-endpoint') || '/buyer/orders/rows.json';
    var summaryEndpoint = root.getAttribute('data-order-summary-endpoint') || '/buyer/orders/summary.json';
    var results = root.querySelector('[data-order-results]');
    var skeleton = root.querySelector('[data-order-skeleton]');

    function announce(message) {
      if (live) live.textContent = message;
    }

    function setBusy(on) {
      if (skeleton) skeleton.hidden = !on;
      if (results) results.setAttribute('aria-busy', on ? 'true' : 'false');
    }

    function appendRows(items) {
      if (!tbody) return;
      items.forEach(function (item) {
        var tr = document.createElement('tr');
        tr.setAttribute('data-order-row', '');
        tr.setAttribute('tabindex', '-1');
        tr.appendChild(codeCell('订单编号', item.order_no || ''));
        tr.appendChild(linkCell('标题', item.detail_url || ('/buyer/orders?order_no=' + encodeURIComponent(item.order_no || '')), item.title || ''));
        tr.appendChild(cell('供应商', item.seller_name || ''));
        tr.appendChild(cell('金额', item.amount_display || '¥0.00'));
        tr.appendChild(cell('状态', item.status_label || ''));
        tr.appendChild(cell('合同', item.contract_no || '—'));
        tr.appendChild(cell('创建时间', item.created_at || ''));
        tr.appendChild(linkCell('操作', item.detail_url || '#', '查看'));
        tbody.appendChild(tr);
      });
      if (table) table.hidden = false;
    }

    if (more) {
      more.addEventListener('click', function () {
        var nextUrl = more.getAttribute('data-next-url') || '';
        var cursor = cursorOf(nextUrl);
        more.disabled = true;
        setBusy(true);
        announce('正在加载更多订单');
        fetch(rowsEndpoint + (cursor ? '?cursor=' + encodeURIComponent(cursor) : '?limit=20'), {
          headers: { Accept: 'application/json' },
          credentials: 'same-origin'
        })
          .then(function (response) { return response.json(); })
          .then(function (payload) {
            if (!payload || payload.ok !== true) throw new Error((payload && payload.error && payload.error.message) || '加载失败');
            var data = payload.data || {};
            appendRows(data.items || []);
            var next = data.next_cursor || '';
            setBusy(false);
            more.disabled = false;
            if (next) {
              var base = nextUrl.split('?')[0] || '/buyer/orders';
              more.setAttribute('data-next-url', base + '?cursor=' + encodeURIComponent(next));
              announce('已加载 ' + (data.items || []).length + ' 笔订单，仍有更多');
            } else {
              more.hidden = true;
              announce('已加载全部订单');
            }
          })
          .catch(function (error) {
            setBusy(false);
            more.disabled = false;
            if (moreFallback) moreFallback.hidden = false;
            announce('加载更多失败：' + error.message + '（可点击无脚本链接重试）');
          });
      });
    }

    if (refreshBtn) {
      refreshBtn.addEventListener('click', function () {
        refreshBtn.disabled = true;
        announce('正在刷新订单汇总');
        fetch(summaryEndpoint, { headers: { Accept: 'application/json' }, credentials: 'same-origin' })
          .then(function (response) { return response.json(); })
          .then(function (payload) {
            if (!payload || payload.ok !== true) throw new Error((payload && payload.error && payload.error.message) || '刷新失败');
            var data = payload.data || {};
            (data.kpis || []).forEach(function (kpi) {
              var el = root.parentNode ? root.parentNode.querySelector('[data-kpi="' + kpi.key + '"] b') : null;
              if (el) el.textContent = kpi.value;
            });
            refreshBtn.disabled = false;
            announce('订单汇总已刷新');
          })
          .catch(function (error) {
            refreshBtn.disabled = false;
            announce('刷新订单汇总失败：' + error.message);
          });
      });
    }

    initStatusTabs('[data-order-status-tab]', '/buyer/orders');
    initCreateShortcut('[data-order-create-form]');
    initAsyncForms('[data-order-create-form], [data-order-actions] form', '[data-order-form-error]', live);

    document.addEventListener('keydown', function (e) {
      if (!root.isConnected || isTyping(e.target) || e.ctrlKey || e.metaKey || e.altKey) return;
      if (e.key === 'c') {
        var confirmForm = document.querySelector('[data-order-form="confirm"]');
        if (confirmForm) {
          e.preventDefault();
          confirmForm.requestSubmit ? confirmForm.requestSubmit() : confirmForm.submit();
        }
      } else if (e.key === 'p') {
        var payForm = document.querySelector('[data-order-form="pay"]');
        if (payForm) {
          e.preventDefault();
          payForm.requestSubmit ? payForm.requestSubmit() : payForm.submit();
        }
      } else if (e.key === 'Escape' && document.querySelector('[data-order-detail]')) {
        e.preventDefault();
        window.location.href = '/buyer/orders';
      }
    });
  }

  function initPayments() {
    var root = document.querySelector('[data-payments]');
    if (!root) return;
    var live = document.querySelector('[data-payment-live]');
    var tbody = root.querySelector('[data-payment-body]');
    var table = root.querySelector('[data-payment-table]');
    var more = root.querySelector('[data-payment-more]');
    var moreFallback = root.querySelector('[data-payment-more-fallback]');
    var refreshBtn = root.querySelector('[data-payment-refresh]');
    var rowsEndpoint = root.getAttribute('data-payment-rows-endpoint') || '/buyer/payments/rows.json';
    var summaryEndpoint = root.getAttribute('data-payment-summary-endpoint') || '/buyer/payments/summary.json';
    var results = root.querySelector('[data-payment-results]');
    var skeleton = root.querySelector('[data-payment-skeleton]');

    function announce(message) {
      if (live) live.textContent = message;
    }

    function setBusy(on) {
      if (skeleton) skeleton.hidden = !on;
      if (results) results.setAttribute('aria-busy', on ? 'true' : 'false');
    }

    function appendRows(items) {
      if (!tbody) return;
      items.forEach(function (item) {
        var tr = document.createElement('tr');
        tr.setAttribute('data-payment-row', '');
        tr.setAttribute('tabindex', '-1');
        tr.appendChild(codeCell('支付单号', item.payment_no || ''));
        tr.appendChild(cell('订单', item.order_no || '—'));
        tr.appendChild(cell('渠道', item.channel_label || ''));
        tr.appendChild(cell('金额', item.amount_display || '¥0.00'));
        tr.appendChild(cell('已退款', item.refunded_display || '¥0.00'));
        tr.appendChild(cell('状态', item.status_label || ''));
        tr.appendChild(cell('渠道流水', item.external_ref || '—'));
        tr.appendChild(cell('创建时间', item.created_at || ''));
        tr.appendChild(linkCell('操作', item.detail_url || '#', '查看'));
        tbody.appendChild(tr);
      });
      if (table) table.hidden = false;
    }

    if (more) {
      more.addEventListener('click', function () {
        var nextUrl = more.getAttribute('data-next-url') || '';
        var cursor = cursorOf(nextUrl);
        more.disabled = true;
        setBusy(true);
        announce('正在加载更多支付单');
        fetch(rowsEndpoint + (cursor ? '?cursor=' + encodeURIComponent(cursor) : '?limit=20'), {
          headers: { Accept: 'application/json' },
          credentials: 'same-origin'
        })
          .then(function (response) { return response.json(); })
          .then(function (payload) {
            if (!payload || payload.ok !== true) throw new Error((payload && payload.error && payload.error.message) || '加载失败');
            var data = payload.data || {};
            appendRows(data.items || []);
            var next = data.next_cursor || '';
            setBusy(false);
            more.disabled = false;
            if (next) {
              var base = nextUrl.split('?')[0] || '/buyer/payments';
              more.setAttribute('data-next-url', base + '?cursor=' + encodeURIComponent(next));
              announce('已加载 ' + (data.items || []).length + ' 笔支付单，仍有更多');
            } else {
              more.hidden = true;
              announce('已加载全部支付单');
            }
          })
          .catch(function (error) {
            setBusy(false);
            more.disabled = false;
            if (moreFallback) moreFallback.hidden = false;
            announce('加载更多失败：' + error.message + '（可点击无脚本链接重试）');
          });
      });
    }

    if (refreshBtn) {
      refreshBtn.addEventListener('click', function () {
        refreshBtn.disabled = true;
        announce('正在刷新支付汇总');
        fetch(summaryEndpoint, { headers: { Accept: 'application/json' }, credentials: 'same-origin' })
          .then(function (response) { return response.json(); })
          .then(function (payload) {
            if (!payload || payload.ok !== true) throw new Error((payload && payload.error && payload.error.message) || '刷新失败');
            var data = payload.data || {};
            (data.kpis || []).forEach(function (kpi) {
              var el = root.parentNode ? root.parentNode.querySelector('[data-kpi="' + kpi.key + '"] b') : null;
              if (el) el.textContent = kpi.value;
            });
            refreshBtn.disabled = false;
            announce('支付汇总已刷新（通知 dry-run）');
          })
          .catch(function (error) {
            refreshBtn.disabled = false;
            announce('刷新支付汇总失败：' + error.message);
          });
      });
    }

    initStatusTabs('[data-payment-status-tab]', '/buyer/payments');
    initCreateShortcut('[data-payment-create-form]');
    initAsyncForms('[data-payment-create-form], [data-payment-actions] form', '[data-payment-form-error]', live);

    document.addEventListener('keydown', function (e) {
      if (!root.isConnected || isTyping(e.target) || e.ctrlKey || e.metaKey || e.altKey) return;
      if (e.key === 'p') {
        var captureForm = document.querySelector('[data-payment-form="capture"]');
        if (captureForm) {
          e.preventDefault();
          captureForm.requestSubmit ? captureForm.requestSubmit() : captureForm.submit();
        }
      } else if (e.key === 'r') {
        var refundForm = document.querySelector('[data-payment-form="refund"]');
        if (refundForm) {
          e.preventDefault();
          refundForm.requestSubmit ? refundForm.requestSubmit() : refundForm.submit();
        }
      } else if (e.key === 'Escape' && document.querySelector('[data-payment-detail]')) {
        e.preventDefault();
        window.location.href = '/buyer/payments';
      }
    });
  }


  function initAfterSales() {
    var root = document.querySelector('[data-after-sales]');
    if (!root) return;
    var live = document.querySelector('[data-after-sales-live]');
    var tbody = root.querySelector('[data-after-sales-body]');
    var table = root.querySelector('[data-after-sales-table]');
    var more = root.querySelector('[data-after-sales-more]');
    var moreFallback = root.querySelector('[data-after-sales-more-fallback]');
    var refreshBtn = root.querySelector('[data-after-sales-refresh]');
    var rowsEndpoint = root.getAttribute('data-after-sales-rows-endpoint') || '/buyer/after-sales/rows.json';
    var summaryEndpoint = root.getAttribute('data-after-sales-summary-endpoint') || '/buyer/after-sales/summary.json';
    var results = root.querySelector('[data-after-sales-results]');
    var skeleton = root.querySelector('[data-after-sales-skeleton]');

    function announce(message) {
      if (live) live.textContent = message;
    }

    function setBusy(on) {
      if (skeleton) skeleton.hidden = !on;
      if (results) results.setAttribute('aria-busy', on ? 'true' : 'false');
    }

    function appendRows(items) {
      if (!tbody) return;
      items.forEach(function (item) {
        var tr = document.createElement('tr');
        tr.setAttribute('data-after-sales-row', '');
        tr.setAttribute('tabindex', '-1');
        tr.appendChild(codeCell('售后编号', item.case_no || ''));
        tr.appendChild(cell('订单', item.order_no || '—'));
        tr.appendChild(cell('供应商', item.seller_name || ''));
        tr.appendChild(cell('类型', item.type_label || ''));
        tr.appendChild(cell('原因', item.reason_label || ''));
        tr.appendChild(cell('金额', item.amount_display || '¥0.00'));
        tr.appendChild(cell('已退款', item.refunded_display || '¥0.00'));
        tr.appendChild(cell('状态', item.status_label || ''));
        tr.appendChild(cell('优先级', item.priority_label || ''));
        tr.appendChild(cell('创建时间', item.created_at || ''));
        tr.appendChild(linkCell('操作', item.detail_url || '#', '查看'));
        tbody.appendChild(tr);
      });
      if (table) table.hidden = false;
    }

    if (more) {
      more.addEventListener('click', function () {
        var nextUrl = more.getAttribute('data-next-url') || '';
        var cursor = cursorOf(nextUrl);
        more.disabled = true;
        setBusy(true);
        announce('正在加载更多售后工单');
        fetch(rowsEndpoint + (cursor ? '?cursor=' + encodeURIComponent(cursor) : '?limit=20'), {
          headers: { Accept: 'application/json' },
          credentials: 'same-origin'
        })
          .then(function (response) { return response.json(); })
          .then(function (payload) {
            if (!payload || payload.ok !== true) throw new Error((payload && payload.error && payload.error.message) || '加载失败');
            var data = payload.data || {};
            appendRows(data.items || []);
            var next = data.next_cursor || '';
            setBusy(false);
            more.disabled = false;
            if (next) {
              var base = nextUrl.split('?')[0] || '/buyer/after-sales';
              more.setAttribute('data-next-url', base + '?cursor=' + encodeURIComponent(next));
              announce('已加载 ' + (data.items || []).length + ' 条售后工单，仍有更多');
            } else {
              more.hidden = true;
              announce('已加载全部售后工单');
            }
          })
          .catch(function (error) {
            setBusy(false);
            more.disabled = false;
            if (moreFallback) moreFallback.hidden = false;
            announce('加载更多失败：' + error.message + '（可点击无脚本链接重试）');
          });
      });
    }

    if (refreshBtn) {
      refreshBtn.addEventListener('click', function () {
        refreshBtn.disabled = true;
        announce('正在刷新售后汇总');
        fetch(summaryEndpoint, { headers: { Accept: 'application/json' }, credentials: 'same-origin' })
          .then(function (response) { return response.json(); })
          .then(function (payload) {
            if (!payload || payload.ok !== true) throw new Error((payload && payload.error && payload.error.message) || '刷新失败');
            var data = payload.data || {};
            (data.kpis || []).forEach(function (kpi) {
              var el = root.parentNode ? root.parentNode.querySelector('[data-kpi="' + kpi.key + '"] b') : null;
              if (el) el.textContent = kpi.value;
            });
            refreshBtn.disabled = false;
            announce('售后汇总已刷新（通知 dry-run）');
          })
          .catch(function (error) {
            refreshBtn.disabled = false;
            announce('刷新售后汇总失败：' + error.message);
          });
      });
    }

    initStatusTabs('[data-after-sales-status-tab]', '/buyer/after-sales');
    initCreateShortcut('[data-after-sales-create-form]');
    initAsyncForms('[data-after-sales-create-form], [data-after-sales-actions] form', '[data-after-sales-form-error]', live);

    document.addEventListener('keydown', function (e) {
      if (!root.isConnected || isTyping(e.target) || e.ctrlKey || e.metaKey || e.altKey) return;
      if (e.key === 'r') {
        var reviewForm = document.querySelector('[data-after-sales-form="review"]');
        if (reviewForm) {
          e.preventDefault();
          reviewForm.requestSubmit ? reviewForm.requestSubmit() : reviewForm.submit();
        }
      } else if (e.key === 'a') {
        var approveForm = document.querySelector('[data-after-sales-form="approve"]');
        if (approveForm) {
          e.preventDefault();
          approveForm.requestSubmit ? approveForm.requestSubmit() : approveForm.submit();
        }
      } else if (e.key === 'f') {
        var refundForm = document.querySelector('[data-after-sales-form="refund"]');
        if (refundForm) {
          e.preventDefault();
          refundForm.requestSubmit ? refundForm.requestSubmit() : refundForm.submit();
        }
      } else if (e.key === 'Escape' && document.querySelector('[data-after-sales-detail]')) {
        e.preventDefault();
        window.location.href = '/buyer/after-sales';
      }
    });
  }

  function initSettlements() {
    var root = document.querySelector('[data-settlements]');
    if (!root) return;
    var live = document.querySelector('[data-settlement-live]');
    var tbody = root.querySelector('[data-settlement-body]');
    var table = root.querySelector('[data-settlement-table]');
    var more = root.querySelector('[data-settlement-more]');
    var moreFallback = root.querySelector('[data-settlement-more-fallback]');
    var refreshBtn = root.querySelector('[data-settlement-refresh]');
    var rowsEndpoint = root.getAttribute('data-settlement-rows-endpoint') || '/finance/settlements/rows.json';
    var summaryEndpoint = root.getAttribute('data-settlement-summary-endpoint') || '/finance/settlements/summary.json';
    var results = root.querySelector('[data-settlement-results]');
    var skeleton = root.querySelector('[data-settlement-skeleton]');

    function announce(message) {
      if (live) live.textContent = message;
    }

    function setBusy(on) {
      if (skeleton) skeleton.hidden = !on;
      if (results) results.setAttribute('aria-busy', on ? 'true' : 'false');
    }

    function appendRows(items) {
      if (!tbody) return;
      items.forEach(function (item) {
        var tr = document.createElement('tr');
        tr.setAttribute('data-settlement-row', '');
        tr.setAttribute('tabindex', '-1');
        tr.appendChild(codeCell('结算编号', item.plan_no || ''));
        tr.appendChild(cell('订单', item.order_no || '—'));
        tr.appendChild(cell('卖家', item.seller_name || ''));
        tr.appendChild(cell('结算总额', item.gross_display || '¥0.00'));
        tr.appendChild(cell('佣金', item.commission_display || '¥0.00'));
        tr.appendChild(cell('卖家净额', item.net_display || '¥0.00'));
        tr.appendChild(cell('状态', item.status_label || ''));
        tr.appendChild(cell('周期', item.cycle || ''));
        tr.appendChild(cell('创建时间', item.created_at || ''));
        tr.appendChild(linkCell('操作', item.detail_url || '#', '查看'));
        tbody.appendChild(tr);
      });
      if (table) table.hidden = false;
    }

    if (more) {
      more.addEventListener('click', function () {
        var nextUrl = more.getAttribute('data-next-url') || '';
        var cursor = cursorOf(nextUrl);
        more.disabled = true;
        setBusy(true);
        announce('正在加载更多结算计划');
        fetch(rowsEndpoint + (cursor ? '?cursor=' + encodeURIComponent(cursor) : '?limit=20'), {
          headers: { Accept: 'application/json' },
          credentials: 'same-origin'
        })
          .then(function (response) { return response.json(); })
          .then(function (payload) {
            if (!payload || payload.ok !== true) throw new Error((payload && payload.error && payload.error.message) || '加载失败');
            var data = payload.data || {};
            appendRows(data.items || []);
            var next = data.next_cursor || '';
            setBusy(false);
            more.disabled = false;
            if (next) {
              var base = nextUrl.split('?')[0] || '/finance/settlements';
              more.setAttribute('data-next-url', base + '?cursor=' + encodeURIComponent(next));
              announce('已加载 ' + (data.items || []).length + ' 个结算计划，仍有更多');
            } else {
              more.hidden = true;
              announce('已加载全部结算计划');
            }
          })
          .catch(function (error) {
            setBusy(false);
            more.disabled = false;
            if (moreFallback) moreFallback.hidden = false;
            announce('加载更多失败：' + error.message + '（可点击无脚本链接重试）');
          });
      });
    }

    if (refreshBtn) {
      refreshBtn.addEventListener('click', function () {
        refreshBtn.disabled = true;
        announce('正在刷新结算汇总');
        fetch(summaryEndpoint, { headers: { Accept: 'application/json' }, credentials: 'same-origin' })
          .then(function (response) { return response.json(); })
          .then(function (payload) {
            if (!payload || payload.ok !== true) throw new Error((payload && payload.error && payload.error.message) || '刷新失败');
            var data = payload.data || {};
            (data.kpis || []).forEach(function (kpi) {
              var el = root.parentNode ? root.parentNode.querySelector('[data-kpi="' + kpi.key + '"] b') : null;
              if (el) el.textContent = kpi.value;
            });
            refreshBtn.disabled = false;
            announce('结算汇总已刷新（放款通知 dry-run）');
          })
          .catch(function (error) {
            refreshBtn.disabled = false;
            announce('刷新结算汇总失败：' + error.message);
          });
      });
    }

    initStatusTabs('[data-settlement-status-tab]', '/finance/settlements');
    initCreateShortcut('[data-settlement-create-form]');
    initAsyncForms('[data-settlement-create-form], [data-settlement-actions] form', '[data-settlement-form-error]', live);

    document.addEventListener('keydown', function (e) {
      if (!root.isConnected || isTyping(e.target) || e.ctrlKey || e.metaKey || e.altKey) return;
      var map = {
        s: 'submit',
        a: 'approve',
        r: 'release',
        c: 'cancel'
      };
      var action = map[e.key];
      if (action) {
        var form = document.querySelector('[data-settlement-form="' + action + '"]');
        if (form) {
          e.preventDefault();
          form.requestSubmit ? form.requestSubmit() : form.submit();
        }
      } else if (e.key === 'Escape' && document.querySelector('[data-settlement-detail]')) {
        e.preventDefault();
        window.location.href = '/finance/settlements';
      }
    });
  }


  function initCredit() {
    var root = document.querySelector('[data-credit]');
    if (!root) return;
    var live = document.querySelector('[data-credit-live]');
    var tbody = root.querySelector('[data-credit-body]');
    var table = root.querySelector('[data-credit-table]');
    var more = root.querySelector('[data-credit-more]');
    var moreFallback = root.querySelector('[data-credit-more-fallback]');
    var refreshBtn = root.querySelector('[data-credit-refresh]');
    var rowsEndpoint = root.getAttribute('data-credit-rows-endpoint') || '/finance/credit/rows.json';
    var summaryEndpoint = root.getAttribute('data-credit-summary-endpoint') || '/finance/credit/summary.json';
    var results = root.querySelector('[data-credit-results]');
    var skeleton = root.querySelector('[data-credit-skeleton]');

    function announce(message) {
      if (live) live.textContent = message;
    }

    function setBusy(on) {
      if (skeleton) skeleton.hidden = !on;
      if (results) results.setAttribute('aria-busy', on ? 'true' : 'false');
    }

    function appendRows(items) {
      if (!tbody) return;
      items.forEach(function (item) {
        var tr = document.createElement('tr');
        tr.setAttribute('data-credit-row', '');
        tr.setAttribute('tabindex', '-1');
        tr.appendChild(codeCell('账户编号', item.account_no || ''));
        tr.appendChild(cell('买家/企业', (item.buyer_name || '') + ' / ' + (item.org_name || '')));
        tr.appendChild(cell('授信额度', item.limit_display || '¥0.00'));
        tr.appendChild(cell('已用额度', item.used_display || '¥0.00'));
        tr.appendChild(cell('可用额度', item.available_display || '¥0.00'));
        tr.appendChild(cell('账期', String(item.due_days || 0) + ' 天'));
        tr.appendChild(cell('状态', item.status_label || ''));
        tr.appendChild(cell('风险', item.risk_label || ''));
        tr.appendChild(cell('信用分', String(item.score || 0)));
        tr.appendChild(cell('创建时间', item.created_at || ''));
        tr.appendChild(linkCell('操作', item.detail_url || '#', '查看'));
        tbody.appendChild(tr);
      });
      if (table) table.hidden = false;
    }

    if (more) {
      more.addEventListener('click', function () {
        var nextUrl = more.getAttribute('data-next-url') || '';
        var cursor = cursorOf(nextUrl);
        more.disabled = true;
        setBusy(true);
        announce('正在加载更多信用账户');
        fetch(rowsEndpoint + (cursor ? '?cursor=' + encodeURIComponent(cursor) : '?limit=20'), {
          headers: { Accept: 'application/json' },
          credentials: 'same-origin'
        })
          .then(function (response) { return response.json(); })
          .then(function (payload) {
            if (!payload || payload.ok !== true) throw new Error((payload && payload.error && payload.error.message) || '加载失败');
            var data = payload.data || {};
            appendRows(data.items || []);
            var next = data.next_cursor || '';
            setBusy(false);
            more.disabled = false;
            if (next) {
              var base = nextUrl.split('?')[0] || '/finance/credit';
              more.setAttribute('data-next-url', base + '?cursor=' + encodeURIComponent(next));
              announce('已加载 ' + (data.items || []).length + ' 个信用账户，仍有更多');
            } else {
              more.hidden = true;
              announce('已加载全部信用账户');
            }
          })
          .catch(function (error) {
            setBusy(false);
            more.disabled = false;
            if (moreFallback) moreFallback.hidden = false;
            announce('加载更多失败：' + error.message + '（可点击无脚本链接重试）');
          });
      });
    }

    if (refreshBtn) {
      refreshBtn.addEventListener('click', function () {
        refreshBtn.disabled = true;
        announce('正在刷新信用汇总');
        fetch(summaryEndpoint, { headers: { Accept: 'application/json' }, credentials: 'same-origin' })
          .then(function (response) { return response.json(); })
          .then(function (payload) {
            if (!payload || payload.ok !== true) throw new Error((payload && payload.error && payload.error.message) || '刷新失败');
            var data = payload.data || {};
            (data.kpis || []).forEach(function (kpi) {
              var el = root.parentNode ? root.parentNode.querySelector('[data-kpi="' + kpi.key + '"] b') : null;
              if (el) el.textContent = kpi.value;
            });
            refreshBtn.disabled = false;
            announce('信用汇总已刷新');
          })
          .catch(function (error) {
            refreshBtn.disabled = false;
            announce('刷新信用汇总失败：' + error.message);
          });
      });
    }

    initStatusTabs('[data-credit-status-tab]', '/finance/credit');
    initCreateShortcut('[data-credit-create-form]');
    initAsyncForms('[data-credit-create-form], [data-credit-actions] form, [data-credit-adjust-form]', '[data-credit-form-error]', live);

    document.addEventListener('keydown', function (e) {
      if (!root.isConnected || isTyping(e.target) || e.ctrlKey || e.metaKey || e.altKey) return;
      var map = { f: 'freeze', u: 'unfreeze', r: 'repay' };
      var action = map[e.key];
      if (action) {
        var form = document.querySelector('[data-credit-form="' + action + '"]');
        if (form) {
          e.preventDefault();
          form.requestSubmit ? form.requestSubmit() : form.submit();
        }
      } else if (e.key === 'l') {
        var adjust = document.querySelector('[data-credit-adjust-form]');
        if (adjust) {
          e.preventDefault();
          var input = adjust.querySelector('input[name="credit_limit"]');
          if (input) input.focus();
        }
      } else if (e.key === 'Escape' && document.querySelector('[data-credit-detail]')) {
        e.preventDefault();
        window.location.href = '/finance/credit';
      }
    });
  }

  function initTradeRisk() {
    var root = document.querySelector('[data-risk]');
    if (!root) return;
    var live = document.querySelector('[data-risk-live]');
    var tbody = root.querySelector('[data-risk-body]');
    var table = root.querySelector('[data-risk-table]');
    var more = root.querySelector('[data-risk-more]');
    var moreFallback = root.querySelector('[data-risk-more-fallback]');
    var refreshBtn = root.querySelector('[data-risk-refresh]');
    var rowsEndpoint = root.getAttribute('data-risk-rows-endpoint') || '/admin/risk-control/rows.json';
    var summaryEndpoint = root.getAttribute('data-risk-summary-endpoint') || '/admin/risk-control/summary.json';
    var results = root.querySelector('[data-risk-results]');
    var skeleton = root.querySelector('[data-risk-skeleton]');

    function announce(message) {
      if (live) live.textContent = message;
    }

    function setBusy(on) {
      if (skeleton) skeleton.hidden = !on;
      if (results) results.setAttribute('aria-busy', on ? 'true' : 'false');
    }

    function appendRows(items) {
      if (!tbody) return;
      items.forEach(function (item) {
        var tr = document.createElement('tr');
        tr.setAttribute('data-risk-row', '');
        tr.setAttribute('tabindex', '-1');
        tr.appendChild(codeCell('事件编号', item.event_no || ''));
        tr.appendChild(cell('订单', item.order_no || '—'));
        tr.appendChild(cell('买家', item.buyer_name || ''));
        tr.appendChild(cell('渠道', item.channel_label || ''));
        tr.appendChild(cell('金额', item.amount_display || '¥0.00'));
        tr.appendChild(cell('风险分', String(item.score || 0)));
        tr.appendChild(cell('风险', item.risk_label || ''));
        tr.appendChild(cell('决策', item.decision_label || ''));
        tr.appendChild(cell('状态', item.status_label || ''));
        tr.appendChild(cell('命中规则', item.rule_hits || '—'));
        tr.appendChild(cell('创建时间', item.created_at || ''));
        tr.appendChild(linkCell('操作', item.detail_url || '#', '查看'));
        tbody.appendChild(tr);
      });
      if (table) table.hidden = false;
    }

    if (more) {
      more.addEventListener('click', function () {
        var nextUrl = more.getAttribute('data-next-url') || '';
        var cursor = cursorOf(nextUrl);
        more.disabled = true;
        setBusy(true);
        announce('正在加载更多风控事件');
        fetch(rowsEndpoint + (cursor ? '?cursor=' + encodeURIComponent(cursor) : '?limit=20'), {
          headers: { Accept: 'application/json' },
          credentials: 'same-origin'
        })
          .then(function (response) { return response.json(); })
          .then(function (payload) {
            if (!payload || payload.ok !== true) throw new Error((payload && payload.error && payload.error.message) || '加载失败');
            var data = payload.data || {};
            appendRows(data.items || []);
            var next = data.next_cursor || '';
            setBusy(false);
            more.disabled = false;
            if (next) {
              var base = nextUrl.split('?')[0] || '/admin/risk-control';
              more.setAttribute('data-next-url', base + '?cursor=' + encodeURIComponent(next));
              announce('已加载 ' + (data.items || []).length + ' 条风控事件，仍有更多');
            } else {
              more.hidden = true;
              announce('已加载全部风控事件');
            }
          })
          .catch(function (error) {
            setBusy(false);
            more.disabled = false;
            if (moreFallback) moreFallback.hidden = false;
            announce('加载更多失败：' + error.message + '（可点击无脚本链接重试）');
          });
      });
    }

    if (refreshBtn) {
      refreshBtn.addEventListener('click', function () {
        refreshBtn.disabled = true;
        announce('正在刷新风控汇总');
        fetch(summaryEndpoint, { headers: { Accept: 'application/json' }, credentials: 'same-origin' })
          .then(function (response) { return response.json(); })
          .then(function (payload) {
            if (!payload || payload.ok !== true) throw new Error((payload && payload.error && payload.error.message) || '刷新失败');
            var data = payload.data || {};
            (data.kpis || []).forEach(function (kpi) {
              var el = root.parentNode ? root.parentNode.querySelector('[data-kpi="' + kpi.key + '"] b') : null;
              if (el) el.textContent = kpi.value;
            });
            refreshBtn.disabled = false;
            announce('风控汇总已刷新（黑名单通知 dry-run）');
          })
          .catch(function (error) {
            refreshBtn.disabled = false;
            announce('刷新风控汇总失败：' + error.message);
          });
      });
    }

    initStatusTabs('[data-risk-status-tab]', '/admin/risk-control');
    initAsyncForms('[data-risk-evaluate-form], [data-risk-actions] form, [data-risk-rule-form]', '[data-risk-form-error]', live);

    document.addEventListener('keydown', function (e) {
      if (!root.isConnected || isTyping(e.target) || e.ctrlKey || e.metaKey || e.altKey) return;
      var map = { v: 'review', a: 'release', b: 'block' };
      var action = map[e.key];
      if (action) {
        var form = document.querySelector('[data-risk-form="' + action + '"]');
        if (form) {
          e.preventDefault();
          form.requestSubmit ? form.requestSubmit() : form.submit();
        }
      } else if (e.key === 'Escape' && document.querySelector('[data-risk-detail]')) {
        e.preventDefault();
        window.location.href = '/admin/risk-control';
      }
    });
  }


  ready(function () {
    initBuyerComparisons();
    initContracts();
    initOrders();
    initPayments();
    initAfterSales();
    initSettlements();
    initCredit();
    initTradeRisk();
  });
})();
