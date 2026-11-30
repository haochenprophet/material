param(
    [Parameter(Mandatory=$true)][string]$Path,
    [string]$OutputPath = ''
)
$ErrorActionPreference = 'Stop'
$Path = [System.IO.Path]::GetFullPath($Path)

Add-Type -AssemblyName System.Runtime.WindowsRuntime
$null = [Windows.Storage.StorageFile,Windows.Storage,ContentType=WindowsRuntime]
$null = [Windows.Storage.Streams.InMemoryRandomAccessStream,Windows.Storage.Streams,ContentType=WindowsRuntime]
$null = [Windows.Media.Ocr.OcrEngine,Windows.Foundation,ContentType=WindowsRuntime]
$null = [Windows.Graphics.Imaging.BitmapDecoder,Windows.Foundation,ContentType=WindowsRuntime]
$null = [Windows.Data.Pdf.PdfDocument,Windows.Data.Pdf,ContentType=WindowsRuntime]

function Await($WinRtTask, [Type]$ResultType) {
    $asTask = [System.WindowsRuntimeSystemExtensions].GetMethods() | Where-Object {
        $_.Name -eq 'AsTask' -and $_.IsGenericMethod -and $_.GetParameters().Count -eq 1
    } | Select-Object -First 1
    $netTask = $asTask.MakeGenericMethod($ResultType).Invoke($null, @($WinRtTask))
    try {
        $netTask.Wait()
    } catch {
        $inner = $_.Exception.InnerException
        throw ('Await failed: ' + $_.Exception.Message + ' | inner=' + ($(if ($null -ne $inner) { $inner.ToString() } else { 'none' })))
    }
    return $netTask.Result
}

function AwaitAction($WinRtAction) {
    $asTask = [System.WindowsRuntimeSystemExtensions].GetMethods() | Where-Object {
        $_.Name -eq 'AsTask' -and (-not $_.IsGenericMethod) -and $_.GetParameters().Count -eq 1
    } | Select-Object -First 1
    $task = $asTask.Invoke($null, @($WinRtAction))
    $task.Wait()
}

function Get-OcrEngine() {
    $engine = [Windows.Media.Ocr.OcrEngine]::TryCreateFromUserProfileLanguages()
    if ($null -eq $engine) { $engine = [Windows.Media.Ocr.OcrEngine]::TryCreateFromLanguage([Windows.Globalization.Language]::new('zh-Hans-CN')) }
    if ($null -eq $engine) { $engine = [Windows.Media.Ocr.OcrEngine]::TryCreateFromLanguage([Windows.Globalization.Language]::new('en-US')) }
    if ($null -eq $engine) { throw 'No Windows OCR language is available' }
    return $engine
}

function Get-OcrLayoutText($Result) {
    $all = @()
    foreach ($line in $Result.Lines) {
        foreach ($word in $line.Words) { $all += $word }
    }
    if ($all.Count -eq 0) { return '' }
    $rows = @()
    foreach ($word in ($all | Sort-Object { $_.BoundingRect.Y }, { $_.BoundingRect.X })) {
        $placed = $false
        foreach ($row in $rows) {
            $tolerance = [Math]::Max(16.0, [double]$word.BoundingRect.Height * 0.7)
            if ([Math]::Abs($word.BoundingRect.Y - $row.Y) -le $tolerance) {
                $row.Words += $word
                $placed = $true
                break
            }
        }
        if (-not $placed) {
            $rows += [PSCustomObject]@{ Y = [double]$word.BoundingRect.Y; Words = @($word) }
        }
    }
    $lines = @()
    foreach ($row in $rows) {
        $cols = @()
        $current = ''
        $previous = $null
        foreach ($word in ($row.Words | Sort-Object { $_.BoundingRect.X })) {
            if ($null -ne $previous) {
                $gap = $word.BoundingRect.X - ($previous.BoundingRect.X + $previous.BoundingRect.Width)
                $threshold = [Math]::Max(14.0, [double]$previous.BoundingRect.Height * 0.8)
                if ($gap -gt $threshold) {
                    $cols += $current.Trim()
                    $current = ''
                }
            }
            $current += $word.Text
            $previous = $word
        }
        if ($current.Trim() -ne '') { $cols += $current.Trim() }
        if ($cols.Count -gt 0) { $lines += ($cols -join "`t") }
    }
    return ($lines -join "`n")
}

function Get-BitmapOcrText($Bitmap) {
    $engine = Get-OcrEngine
    $result = Await ($engine.RecognizeAsync($Bitmap)) ([Windows.Media.Ocr.OcrResult])
    return Get-OcrLayoutText $result
}

$ext = [System.IO.Path]::GetExtension($Path).ToLowerInvariant()
if ($ext -eq '.pdf') {
    $file = Await ([Windows.Storage.StorageFile]::GetFileFromPathAsync($Path)) ([Windows.Storage.StorageFile])
    $pdf = Await ([Windows.Data.Pdf.PdfDocument]::LoadFromFileAsync($file)) ([Windows.Data.Pdf.PdfDocument])
    $texts = @()
    for ($i = 0; $i -lt $pdf.PageCount; $i++) {
        $page = $pdf.GetPage([uint32]$i)
        $stream = New-Object Windows.Storage.Streams.InMemoryRandomAccessStream
        $action = $page.RenderToStreamAsync($stream)
        AwaitAction $action
        $decoder = Await ([Windows.Graphics.Imaging.BitmapDecoder]::CreateAsync($stream)) ([Windows.Graphics.Imaging.BitmapDecoder])
        $bitmap = Await ($decoder.GetSoftwareBitmapAsync()) ([Windows.Graphics.Imaging.SoftwareBitmap])
        $texts += (Get-BitmapOcrText $bitmap)
    }
    $text = ($texts | Where-Object { $_ -and $_.Trim() -ne '' }) -join "`n"
} else {
    $file = Await ([Windows.Storage.StorageFile]::GetFileFromPathAsync($Path)) ([Windows.Storage.StorageFile])
    $stream = Await ($file.OpenAsync([Windows.Storage.FileAccessMode]::Read)) ([Windows.Storage.Streams.IRandomAccessStream])
    $decoder = Await ([Windows.Graphics.Imaging.BitmapDecoder]::CreateAsync($stream)) ([Windows.Graphics.Imaging.BitmapDecoder])
    $bitmap = Await ($decoder.GetSoftwareBitmapAsync()) ([Windows.Graphics.Imaging.SoftwareBitmap])
    $text = Get-BitmapOcrText $bitmap
}

if ($OutputPath -ne '') {
    [System.IO.File]::WriteAllText($OutputPath, $text, (New-Object System.Text.UTF8Encoding($false)))
    exit 0
}
$text
