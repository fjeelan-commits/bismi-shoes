param(
    [string]$PrinterName = "EPSON TM-T(203dpi) Receipt6"
)

$ErrorActionPreference = "Stop"

$cfg = Get-PrintConfiguration -PrinterName $PrinterName
[xml]$ticket = $cfg.PrintTicketXML
$ns = New-Object System.Xml.XmlNamespaceManager($ticket.NameTable)
$ns.AddNamespace("psf", "http://schemas.microsoft.com/windows/2003/08/printing/printschemaframework")
$ns.AddNamespace("psk", "http://schemas.microsoft.com/windows/2003/08/printing/printschemakeywords")

$media = $ticket.SelectSingleNode("//psf:Feature[@name='psk:PageMediaSize']", $ns)
if (-not $media) {
    throw "PageMediaSize was not found in the printer ticket"
}

$option = $media.SelectSingleNode("psf:Option", $ns)
if (-not $option) {
    throw "PageMediaSize option was not found in the printer ticket"
}
$option.SetAttribute("name", "ns0000:Option7")

$width = $option.SelectSingleNode("psf:ScoredProperty[@name='psk:MediaSizeWidth']/psf:Value", $ns)
$height = $option.SelectSingleNode("psf:ScoredProperty[@name='psk:MediaSizeHeight']/psf:Value", $ns)
if ($width) { $width.InnerText = "80000" }
if ($height) { $height.InnerText = "3276000" }

Set-PrintConfiguration -PrinterName $PrinterName -PrintTicketXml $ticket.OuterXml

$check = Get-PrintConfiguration -PrinterName $PrinterName
[xml]$checkTicket = $check.PrintTicketXML
$selected = $checkTicket.SelectSingleNode("//psf:Feature[@name='psk:PageMediaSize']/psf:Option", $ns)
$selectedHeight = $checkTicket.SelectSingleNode("//psf:Feature[@name='psk:PageMediaSize']/psf:Option/psf:ScoredProperty[@name='psk:MediaSizeHeight']/psf:Value", $ns)
Write-Output ("ticket-option={0} height={1}" -f $selected.name, $(if ($selectedHeight) { $selectedHeight.InnerText } else { "" }))

Add-Type -AssemblyName System.Drawing
$settings = New-Object System.Drawing.Printing.PrinterSettings
$settings.PrinterName = $PrinterName
$paper = $settings.DefaultPageSettings.PaperSize
$margins = $settings.DefaultPageSettings.Margins
Write-Output ("paper={0} {1}x{2} hundredths-inch margins={3},{4},{5},{6}" -f $paper.PaperName, $paper.Width, $paper.Height, $margins.Left, $margins.Right, $margins.Top, $margins.Bottom)
