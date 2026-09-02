Add-Type -AssemblyName System.Drawing

$sourcePath = "C:\Users\khali\.gemini\antigravity\brain\65d68798-de64-4be8-af0d-2a4bb87e56c6\.user_uploaded\media_1788316020945.jpg"
$destFolder = "C:\Users\khali\.gemini\antigravity\scratch\senja-resto-cafe\assets\images\menu"

if (-not (Test-Path $destFolder)) {
    New-Item -ItemType Directory -Path $destFolder -Force
}

$destPath = Join-Path $destFolder "beef-teriyaki-set.jpg"

$srcImg = [System.Drawing.Image]::FromFile($sourcePath)
Write-Host "Source Dimensions: $($srcImg.Width) x $($srcImg.Height)"

# In media_1788316020945.jpg, the "GAMBAR BARU (GUNAKAN INI)" box is in the bottom right quadrant.
# Let's crop x: 55%, y: 46%, width: 42.5%, height: 33.5%
$cropX = [int]($srcImg.Width * 0.552)
$cropY = [int]($srcImg.Height * 0.463)
$cropWidth = [int]($srcImg.Width * 0.424)
$cropHeight = [int]($srcImg.Height * 0.334)

$cropRect = New-Object System.Drawing.Rectangle($cropX, $cropY, $cropWidth, $cropHeight)
$bmp = New-Object System.Drawing.Bitmap($cropWidth, $cropHeight)
$g = [System.Drawing.Graphics]::FromImage($bmp)
$g.InterpolationMode = [System.Drawing.Drawing2D.InterpolationMode]::HighQualityBicubic
$g.DrawImage($srcImg, (New-Object System.Drawing.Rectangle(0, 0, $cropWidth, $cropHeight)), $cropRect, [System.Drawing.GraphicsUnit]::Pixel)

$bmp.Save($destPath, [System.Drawing.Imaging.ImageFormat]::Jpeg)

$g.Dispose()
$bmp.Dispose()
$srcImg.Dispose()

Write-Host "Cropped image successfully saved to: $destPath"
