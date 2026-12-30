param(
    [Parameter(Mandatory = $true)][string]$PdfPath,
    [string]$PrinterName = "EPSON TM-T(203dpi) Receipt6"
)

$ErrorActionPreference = "Stop"

if (-not (Test-Path -LiteralPath $PdfPath)) {
    throw "PDF was not found: $PdfPath"
}

Add-Type -AssemblyName System.Runtime.WindowsRuntime
Add-Type -AssemblyName System.Drawing

$asTaskGeneric = ([System.WindowsRuntimeSystemExtensions].GetMethods() | Where-Object {
    $_.Name -eq "AsTask" -and $_.GetParameters().Count -eq 1 -and $_.GetParameters()[0].ParameterType.Name -eq "IAsyncOperation``1"
})[0]

function Await($WinRtTask, $ResultType) {
    $asTask = $asTaskGeneric.MakeGenericMethod($ResultType)
    $netTask = $asTask.Invoke($null, @($WinRtTask))
    $netTask.Wait(-1) | Out-Null
    return $netTask.Result
}

function AwaitAction($WinRtAction) {
    $asTask = ([System.WindowsRuntimeSystemExtensions].GetMethods() | Where-Object {
        $_.Name -eq "AsTask" -and $_.GetParameters().Count -eq 1 -and $_.GetParameters()[0].ParameterType.Name -eq "IAsyncAction"
    })[0]
    $netTask = $asTask.Invoke($null, @($WinRtAction))
    $netTask.Wait(-1) | Out-Null
}

[Windows.Storage.StorageFile, Windows.Storage, ContentType = WindowsRuntime] | Out-Null
[Windows.Data.Pdf.PdfDocument, Windows.Data.Pdf, ContentType = WindowsRuntime] | Out-Null
[Windows.Storage.Streams.InMemoryRandomAccessStream, Windows.Storage.Streams, ContentType = WindowsRuntime] | Out-Null

$fullPdf = (Resolve-Path -LiteralPath $PdfPath).Path
$file = Await ([Windows.Storage.StorageFile]::GetFileFromPathAsync($fullPdf)) ([Windows.Storage.StorageFile])
$pdf = Await ([Windows.Data.Pdf.PdfDocument]::LoadFromFileAsync($file)) ([Windows.Data.Pdf.PdfDocument])
if ($pdf.PageCount -lt 1) {
    throw "PDF has no pages"
}

$page = $pdf.GetPage(0)
$pageWidthDip = [double]$page.Size.Width
$pageHeightDip = [double]$page.Size.Height
$dpi = 203.0
$destWidth = [uint32][Math]::Max(1, [Math]::Round($pageWidthDip / 96.0 * $dpi))
$destHeight = [uint32][Math]::Max(1, [Math]::Round($pageHeightDip / 96.0 * $dpi))

$stream = New-Object Windows.Storage.Streams.InMemoryRandomAccessStream
$opts = New-Object Windows.Data.Pdf.PdfPageRenderOptions
$opts.DestinationWidth = $destWidth
$opts.DestinationHeight = $destHeight
AwaitAction ($page.RenderToStreamAsync($stream, $opts))
$reader = New-Object Windows.Storage.Streams.DataReader($stream.GetInputStreamAt(0))
Await ($reader.LoadAsync([uint32]$stream.Size)) ([uint32]) | Out-Null
$bytes = New-Object byte[] $stream.Size
$reader.ReadBytes($bytes)
$page.Dispose()

$ms = New-Object System.IO.MemoryStream(,$bytes)
$bitmap = [System.Drawing.Bitmap]::FromStream($ms)

$paperWidth = [int][Math]::Max(1, [Math]::Round($pageWidthDip / 96.0 * 100.0))
$paperHeight = [int][Math]::Max(1, [Math]::Round($pageHeightDip / 96.0 * 100.0))

$printDoc = New-Object System.Drawing.Printing.PrintDocument
$printDoc.PrinterSettings.PrinterName = $PrinterName
if (-not $printDoc.PrinterSettings.IsValid) {
    $bitmap.Dispose()
    $ms.Dispose()
    throw "Printer is not available: $PrinterName"
}

$paper = New-Object System.Drawing.Printing.PaperSize("BismiReceipt", $paperWidth, $paperHeight)
$printDoc.DefaultPageSettings.PaperSize = $paper
$printDoc.DefaultPageSettings.Margins = New-Object System.Drawing.Printing.Margins(0, 0, 0, 0)
$printDoc.DefaultPageSettings.Landscape = $false
$printDoc.OriginAtMargins = $false
$printDoc.PrintController = New-Object System.Drawing.Printing.StandardPrintController

$printDoc.add_PrintPage({
    param($sender, $e)
    $e.Graphics.InterpolationMode = [System.Drawing.Drawing2D.InterpolationMode]::NearestNeighbor
    $e.Graphics.PixelOffsetMode = [System.Drawing.Drawing2D.PixelOffsetMode]::Half
    $destX = -[float]$e.PageSettings.HardMarginX
    $destY = -[float]$e.PageSettings.HardMarginY
    $e.Graphics.DrawImage($bitmap, $destX, $destY, $e.PageBounds.Width, $e.PageBounds.Height)
    $e.HasMorePages = $false
})

try {
    $printDoc.Print()
    Write-Output ("printed {0}x{1} hundredths-inch on {2}" -f $paperWidth, $paperHeight, $PrinterName)
} finally {
    $printDoc.Dispose()
    $bitmap.Dispose()
    $ms.Dispose()
}
