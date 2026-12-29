# Builds browser ICO/PNG files from the template's MU vector source. Windows CLI only.
param([string]$Template='default')
$ErrorActionPreference='Stop'
if($Template -notmatch '^[A-Za-z0-9_-]+$'){throw 'Invalid template name.'}
$taskRoot=Split-Path (Split-Path $PSScriptRoot -Parent) -Parent
$taskTheme=Join-Path $taskRoot ('templates\'+$Template)
if(!(Test-Path -LiteralPath (Join-Path $taskTheme 'index.php'))){throw 'Template is not installed.'}
[xml]$taskSvg=[IO.File]::ReadAllText((Join-Path $taskTheme 'favicon.svg'))
Add-Type -AssemblyName System.Drawing
$taskCulture=[Globalization.CultureInfo]::InvariantCulture
function Convert-IconPath([string]$Data){
    $tokens=[regex]::Matches($Data,'[MLCZ]|-?\d+(?:\.\d+)?')
    $path=New-Object Drawing.Drawing2D.GraphicsPath
    $position=0;$previousX=0.0;$previousY=0.0
    while($position -lt $tokens.Count){
        $command=$tokens[$position++].Value
        switch($command){
            'M' {$previousX=[double]::Parse($tokens[$position++].Value,$taskCulture);$previousY=[double]::Parse($tokens[$position++].Value,$taskCulture);$path.StartFigure()}
            'L' {$nextX=[double]::Parse($tokens[$position++].Value,$taskCulture);$nextY=[double]::Parse($tokens[$position++].Value,$taskCulture);$path.AddLine([single]$previousX,[single]$previousY,[single]$nextX,[single]$nextY);$previousX=$nextX;$previousY=$nextY}
            'C' {$curve=@();for($point=0;$point -lt 6;$point++){$curve+=[single]::Parse($tokens[$position++].Value,$taskCulture)};$path.AddBezier([single]$previousX,[single]$previousY,$curve[0],$curve[1],$curve[2],$curve[3],$curve[4],$curve[5]);$previousX=$curve[4];$previousY=$curve[5]}
            'Z' {$path.CloseFigure()}
            default {throw 'Unsupported favicon path command.'}
        }
    }
    return $path
}
$taskImages=@()
foreach($taskSize in @(16,32,48,64,128,256)){
    $taskCanvas=New-Object Drawing.Bitmap ($taskSize*4),($taskSize*4),([Drawing.Imaging.PixelFormat]::Format32bppArgb)
    $taskGraphics=[Drawing.Graphics]::FromImage($taskCanvas)
    $taskGraphics.SmoothingMode=[Drawing.Drawing2D.SmoothingMode]::AntiAlias
    $taskGraphics.Clear([Drawing.Color]::Transparent)
    $taskGraphics.ScaleTransform([single]($taskSize*4/64),[single]($taskSize*4/64))
    $taskCircle=$taskSvg.svg.circle
    $taskRadius=[single]::Parse($taskCircle.r,$taskCulture)
    $taskCenterX=[single]::Parse($taskCircle.cx,$taskCulture);$taskCenterY=[single]::Parse($taskCircle.cy,$taskCulture)
    $taskBounds=New-Object Drawing.RectangleF ([single]($taskCenterX-$taskRadius)),([single]($taskCenterY-$taskRadius)),([single]($taskRadius*2)),([single]($taskRadius*2))
    $taskStops=$taskSvg.svg.defs.linearGradient.stop
    $taskFill=New-Object Drawing.Drawing2D.LinearGradientBrush $taskBounds,([Drawing.ColorTranslator]::FromHtml($taskStops[0].GetAttribute('stop-color'))),([Drawing.ColorTranslator]::FromHtml($taskStops[1].GetAttribute('stop-color'))),([Drawing.Drawing2D.LinearGradientMode]::Vertical)
    $taskPen=New-Object Drawing.Pen ([Drawing.ColorTranslator]::FromHtml($taskCircle.stroke)),([single]::Parse($taskCircle.GetAttribute('stroke-width'),$taskCulture))
    $taskGraphics.FillEllipse($taskFill,$taskBounds);$taskGraphics.DrawEllipse($taskPen,$taskBounds)
    foreach($taskShape in $taskSvg.svg.path){
        $taskPath=Convert-IconPath $taskShape.d
        $taskBrush=New-Object Drawing.SolidBrush ([Drawing.ColorTranslator]::FromHtml($taskShape.fill))
        $taskGraphics.FillPath($taskBrush,$taskPath);$taskBrush.Dispose();$taskPath.Dispose()
    }
    $taskFill.Dispose();$taskPen.Dispose();$taskGraphics.Dispose()
    $taskImage=New-Object Drawing.Bitmap $taskSize,$taskSize,([Drawing.Imaging.PixelFormat]::Format32bppArgb)
    $taskResize=[Drawing.Graphics]::FromImage($taskImage)
    $taskResize.CompositingMode=[Drawing.Drawing2D.CompositingMode]::SourceCopy
    $taskResize.InterpolationMode=[Drawing.Drawing2D.InterpolationMode]::HighQualityBicubic
    $taskResize.PixelOffsetMode=[Drawing.Drawing2D.PixelOffsetMode]::HighQuality
    $taskResize.DrawImage($taskCanvas,0,0,$taskSize,$taskSize);$taskResize.Dispose();$taskCanvas.Dispose()
    $taskStream=New-Object IO.MemoryStream
    $taskImage.Save($taskStream,[Drawing.Imaging.ImageFormat]::Png)
    $taskImages+=@{Size=$taskSize;Bytes=$taskStream.ToArray()}
    if($taskSize -eq 256){$taskImage.Save((Join-Path $taskTheme 'favicon.png'),[Drawing.Imaging.ImageFormat]::Png)}
    $taskStream.Dispose();$taskImage.Dispose()
}
$taskOutput=New-Object IO.MemoryStream
$taskWriter=New-Object IO.BinaryWriter $taskOutput
$taskWriter.Write([uint16]0);$taskWriter.Write([uint16]1);$taskWriter.Write([uint16]$taskImages.Count)
$taskOffset=6+16*$taskImages.Count
foreach($taskEntry in $taskImages){
    $taskDimension=if($taskEntry.Size -eq 256){0}else{$taskEntry.Size}
    $taskWriter.Write([byte]$taskDimension);$taskWriter.Write([byte]$taskDimension);$taskWriter.Write([byte]0);$taskWriter.Write([byte]0)
    $taskWriter.Write([uint16]1);$taskWriter.Write([uint16]32);$taskWriter.Write([uint32]$taskEntry.Bytes.Length);$taskWriter.Write([uint32]$taskOffset)
    $taskOffset+=$taskEntry.Bytes.Length
}
foreach($taskEntry in $taskImages){$taskWriter.Write([byte[]]$taskEntry.Bytes)}
$taskWriter.Flush();[IO.File]::WriteAllBytes((Join-Path $taskTheme 'favicon.ico'),$taskOutput.ToArray())
$taskWriter.Dispose();$taskOutput.Dispose()
Write-Output 'Created circular MU favicon: SVG, 256px PNG and six-size ICO (16–256px).'
