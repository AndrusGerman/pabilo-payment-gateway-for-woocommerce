# Build the installable ZIP, stage an existing WordPress.org SVN checkout, or both.
[CmdletBinding()]
param(
    [string] $ZipPath,
    [string] $SvnDir
)
$ErrorActionPreference = 'Stop'
if (-not $ZipPath -and -not $SvnDir) {
    throw 'Indica -ZipPath para generar el plugin o -SvnDir para preparar una copia de SVN.'
}

$slug = 'pabilo-payment-gateway-for-woocommerce'
$files = @(
    "$slug.php"
    'readme.txt'
    'readme-es.txt'
    'assets/js/pabilo-blocks.js'
    'includes/class-pabilopg-blocks-integration.php'
)
$header = Get-Content -LiteralPath (Join-Path $PSScriptRoot "$slug.php") -Raw
$version = [regex]::Match($header, '(?m)^\s*\* Version:\s*([\d.]+)').Groups[1].Value
if (-not $version -or -not $header.Contains("define( 'PABILOPG_VERSION', '$version' )")) {
    throw 'Revisa la versión del plugin.'
}
foreach ($file in $files) {
    $path = Join-Path $PSScriptRoot $file
    if (-not (Test-Path -LiteralPath $path -PathType Leaf)) { throw "Falta $file" }
    if ($file -like 'readme*' -and -not ((Get-Content -LiteralPath $path) -contains "Stable tag: $version")) {
        throw "Revisa la versión de $file"
    }
}

if ($ZipPath) {
    Add-Type -AssemblyName System.IO.Compression.FileSystem
    $archivePath = $ExecutionContext.SessionState.Path.GetUnresolvedProviderPathFromPSPath($ZipPath)
    $archive = [System.IO.Compression.ZipFile]::Open($archivePath, [System.IO.Compression.ZipArchiveMode]::Create)
    try {
        foreach ($file in $files) {
            [void] [System.IO.Compression.ZipFileExtensions]::CreateEntryFromFile(
                $archive, (Join-Path $PSScriptRoot $file), "$slug/$file"
            )
        }
    } finally {
        $archive.Dispose()
    }
    Get-FileHash -LiteralPath $archivePath -Algorithm SHA256
}
if ($SvnDir) {
    $root = (Resolve-Path -LiteralPath $SvnDir).Path
    if (-not (Test-Path -LiteralPath (Join-Path $root '.svn')) -or
        -not (Test-Path -LiteralPath (Join-Path $root "trunk/$slug.php"))) {
        throw 'Indica la raíz del checkout SVN existente de Pabilo.'
    }
    foreach ($file in $files) {
        $target = Join-Path $root "trunk/$file"
        [void] [System.IO.Directory]::CreateDirectory([System.IO.Path]::GetDirectoryName($target))
        Copy-Item -LiteralPath (Join-Path $PSScriptRoot $file) -Destination $target
    }
    foreach ($image in @('icon-256x256.jpg', 'logo-pabilo.jpg')) {
        Copy-Item -LiteralPath (Join-Path $PSScriptRoot "assets/$image") -Destination (Join-Path $root "assets/$image")
    }
    Write-Output "Versión $version preparada. Revisa svn status y svn diff antes de publicar."
}
