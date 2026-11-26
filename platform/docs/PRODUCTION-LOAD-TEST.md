# 生产压测：工具、结果与边界

## 已执行（本地生产形态基线）

工具：ApacheBench 2.3  
目标：`http://127.0.0.1:8095/api/v1/health`  
命令：

```powershell
ab.exe -n 1000 -c 50 http://127.0.0.1:8095/api/v1/health
```

结果：

```text
Concurrency Level:      50
Complete requests:      1000
Failed requests:        0
Time taken:             6.125 s
Requests per second:    163.27
Time per request:       306.243 ms (mean)
50%: 292 ms
95%: 399 ms
99%: 412 ms
100%: 419 ms
```

原始输出：`storage/loadtest-ab.txt`

结论：

- 本地 PHP 内置服务器 / 单进程形态下，0 失败；
- 该结果**不是生产集群吞吐**，不能用来宣称 10k/40k 并发；
- 内置服务器单线程会限制并发，真实生产应使用 PHP-FPM/Nginx 多进程。

## 生产压测脚本

已提供 k6：

```text
deploy/k6-load-test.js
```

运行：

```powershell
$env:BASE_URL='https://生产域名'; $env:VUS='200'; $env:DURATION='5m'
k6 run deploy/k6-load-test.js
```

阈值：

```text
http_req_failed < 1%
p95 < 800ms
p99 < 1500ms
```

## 生产前必须补齐

1. Nginx + PHP-FPM 多 worker；
2. 独立数据库/连接池；
3. 真实登录态与下单链路压测（非仅 health）；
4. 多机施压与监控；
5. 明确不宣称未跑出的容量数字。


## 追加压测（5000/100）

`	ext
Complete requests: 5000
Failed: 0
Time: 30.853s
RPS: 162.06
mean: 617ms
p95: 724ms
p99: 808ms
` 


## FPM/多机现状

- 本机未安装 php-fpm / k6；仅有 php-cgi 与 ApacheBench。
- 已提供 [php-fpm-pool.conf](deploy/php-fpm-pool.conf)、[nginx-material.conf](deploy/nginx-material.conf)、[k6-multi-scenario.js](deploy/k6-multi-scenario.js)。
- 未执行 FPM/多机 k6；不能宣称生产并发。
