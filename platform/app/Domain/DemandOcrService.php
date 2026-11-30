<?php
declare(strict_types=1);

/**
 * 可插拔 OCR 适配器。
 *
 * 配置（环境变量，均为可信运维配置，不接收用户输入）：
 *   DEMAND_OCR_CMD='["tesseract","{image}"]'  # JSON 数组；{image} 占位，缺省追加图片路径
 *   DEMAND_PDFTOPPM_BIN=/usr/bin/pdftoppm         # 扫描 PDF 转图片
 *   DEMAND_OCR_LANG=chi_sim+eng                   # 可选
 *
 * 未配置时 enabled()=false，导入流程给出可操作提示，不假装成功。
 */
final class DemandOcrService
{
    private const TIMEOUT_SECONDS = 30;

    /** @return array<int,string> */
    public function command(): array
    {
        $raw = trim((string) (getenv('DEMAND_OCR_CMD') ?: ''));
        if ($raw === '') { return []; }
        $decoded = json_decode($raw, true);
        if (!is_array($decoded) || $decoded === []) { return []; }
        $cmd = [];
        foreach ($decoded as $part) {
            if (!is_string($part) || $part === '') { return []; }
            $cmd[] = $part;
        }
        return $cmd;
    }

    public function enabled(): bool
    {
        return $this->command() !== [];
    }

    /** @return array{enabled:bool,command:string,pdftoppm:bool,message:string} */
    public function status(): array
    {
        $cmd = $this->command();
        $pdftoppm = trim((string) (getenv('DEMAND_PDFTOPPM_BIN') ?: ''));
        return [
            'enabled' => $cmd !== [],
            'command' => $cmd !== [] ? implode(' ', $cmd) : '',
            'pdftoppm' => $pdftoppm !== '',
            'message' => $cmd !== [] ? 'OCR 已配置' : '未配置 OCR；扫描件请先转 Word/Excel 或设置 DEMAND_OCR_CMD',
        ];
    }

    public function textFromImage(string $path): string
    {
        if (!is_file($path) || !is_readable($path)) { throw new RuntimeException('OCR 图片不可读'); }
        $cmd = $this->command();
        if ($cmd === []) { throw new RuntimeException('未配置 OCR：请设置 DEMAND_OCR_CMD（JSON 命令数组）'); }
        $hasPlaceholder = false;
        foreach ($cmd as $i => $part) {
            if (str_contains($part, '{image}')) { $cmd[$i] = str_replace('{image}', $path, $part); $hasPlaceholder = true; }
        }
        if (!$hasPlaceholder) { $cmd[] = $path; }
        $lang = trim((string) (getenv('DEMAND_OCR_LANG') ?: ''));
        if ($lang !== '' && !$hasPlaceholder) { array_splice($cmd, count($cmd) - 1, 0, ['-l', $lang]); }
        $text = trim($this->run($cmd));
        if ($text === '') { throw new RuntimeException('OCR 未识别到文本'); }
        return $text;
    }

    public function textFromPdf(string $path): string
    {
        $pdftoppm = trim((string) (getenv('DEMAND_PDFTOPPM_BIN') ?: ''));
        if ($pdftoppm === '') { throw new RuntimeException('未配置 PDF 转图片：请设置 DEMAND_PDFTOPPM_BIN'); }
        if ($this->command() === []) { throw new RuntimeException('未配置 OCR：请设置 DEMAND_OCR_CMD'); }
        $dir = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'demand-ocr-' . bin2hex(random_bytes(6));
        if (!mkdir($dir, 0700, true) && !is_dir($dir)) { throw new RuntimeException('无法创建 OCR 临时目录'); }
        $prefix = $dir . DIRECTORY_SEPARATOR . 'page';
        try {
            $this->run([$pdftoppm, '-r', '150', '-png', $path, $prefix]);
            $pages = glob($prefix . '*.png') ?: [];
            sort($pages);
            if ($pages === []) { throw new RuntimeException('PDF 转图片失败'); }
            $text = '';
            foreach ($pages as $page) { $text .= $this->textFromImage($page) . "\n"; }
            return trim($text);
        } finally {
            foreach (glob($dir . DIRECTORY_SEPARATOR . '*') ?: [] as $file) { @unlink($file); }
            @rmdir($dir);
        }
    }

    /** @param array<int,string> $cmd */
    private function run(array $cmd): string
    {
        $descriptors = [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']];
        $process = @proc_open($cmd, $descriptors, $pipes);
        if (!is_resource($process)) { throw new RuntimeException('OCR 进程启动失败'); }
        fclose($pipes[0]);
        stream_set_blocking($pipes[1], false);
        stream_set_blocking($pipes[2], false);
        $stdout = '';
        $stderr = '';
        $started = time();
        while (true) {
            $stdout .= (string) stream_get_contents($pipes[1]);
            $stderr .= (string) stream_get_contents($pipes[2]);
            $status = proc_get_status($process);
            if (!$status['running']) { break; }
            if (time() - $started > self::TIMEOUT_SECONDS) {
                proc_terminate($process, 9);
                break;
            }
            usleep(50000);
        }
        $stdout .= (string) stream_get_contents($pipes[1]);
        $stderr .= (string) stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        $code = proc_close($process);
        if ($code !== 0 && trim($stdout) === '') {
            throw new RuntimeException('OCR 进程失败：' . mb_substr(trim($stderr), 0, 200));
        }
        return $stdout;
    }
}
