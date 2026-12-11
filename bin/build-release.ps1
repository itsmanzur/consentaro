# Build a WordPress.org-ready ZIP as consentaro-<version>.zip
# Usage: powershell -File bin/build-release.ps1

$ErrorActionPreference = "Stop"
$root = Split-Path -Parent (Split-Path -Parent $MyInvocation.MyCommand.Path)
Set-Location $root

# Read the version straight from the plugin header so this never drifts out of
# sync with consentaro.php / readme.txt again.
$pluginHeader = Get-Content (Join-Path $root "consentaro.php") -Raw
if ($pluginHeader -notmatch "Version:\s*([0-9][0-9.]*)") {
	throw "Could not read Version from consentaro.php"
}
$version = $Matches[1]
$slug = "consentaro"
$distIgnorePath = Join-Path $root ".distignore"
$stagingParent = Join-Path $env:TEMP "consentaro-release-staging"
$staging = Join-Path $stagingParent $slug
$outZip = Join-Path $root "dist\$slug-$version.zip"

Write-Host "Building admin assets..."
npm run build

if (Test-Path $stagingParent) {
	Remove-Item -Recurse -Force $stagingParent
}
New-Item -ItemType Directory -Path $staging -Force | Out-Null
New-Item -ItemType Directory -Path (Join-Path $root "dist") -Force | Out-Null

$excludePatterns = @()
$negatePatterns = @()
if (Test-Path $distIgnorePath) {
	Get-Content $distIgnorePath |
		ForEach-Object { $_.Trim() } |
		Where-Object { $_ -ne "" -and -not $_.StartsWith("#") } |
		ForEach-Object {
			if ($_.StartsWith("!")) {
				$negatePatterns += $_.Substring(1)
			} else {
				$excludePatterns += $_
			}
		}
}

function Test-DistPatternMatch([string]$norm, [string]$rawPattern) {
	$pat = $rawPattern.Replace("\", "/").TrimEnd("/")
	if ($norm -eq $pat) { return $true }
	if ($norm.StartsWith("$pat/")) { return $true }
	# simple glob: *.pdf
	if ($pat.StartsWith("*.") -and $norm.EndsWith($pat.Substring(1))) { return $true }
	# directory glob: docs/*.md
	if ($pat -match "^(.*)/\*(\.[^/]+)$") {
		$dir = $Matches[1]
		$ext = $Matches[2]
		if ($norm.StartsWith("$dir/") -and $norm.EndsWith($ext) -and -not $norm.Substring($dir.Length + 1).Contains("/")) {
			return $true
		}
	}
	return $false
}

function Should-Exclude([string]$relativePath) {
	$norm = $relativePath.Replace("\", "/")

	$excluded = $false
	foreach ($p in $excludePatterns) {
		if (Test-DistPatternMatch $norm $p) { $excluded = $true; break }
	}
	if (-not $excluded) { return $false }

	# A more specific "!pattern" un-excludes a file an exclude pattern matched.
	foreach ($p in $negatePatterns) {
		if (Test-DistPatternMatch $norm $p) { return $false }
	}
	return $true
}

Write-Host "Copying files to staging ($slug/)..."
Get-ChildItem -Path $root -Recurse -Force | Where-Object {
	-not $_.PSIsContainer
} | ForEach-Object {
	$rel = $_.FullName.Substring($root.Length).TrimStart("\", "/")
	if ($rel.StartsWith("dist\") -or $rel.StartsWith("dist/")) { return }
	if ($rel.StartsWith(".git\") -or $rel.StartsWith(".git/")) { return }
	if (Should-Exclude $rel) { return }

	$dest = Join-Path $staging $rel
	$destDir = Split-Path -Parent $dest
	if (-not (Test-Path $destDir)) {
		New-Item -ItemType Directory -Path $destDir -Force | Out-Null
	}
	Copy-Item -LiteralPath $_.FullName -Destination $dest -Force
}

# Required built files check
$required = @(
	"assets\build\admin.js",
	"assets\js\banner.js",
	"assets\js\gtm-loader.js",
	"assets\js\woo.js",
	"assets\js\wp-consent.js",
	"assets\css\banner.css",
	"consentaro.php",
	"readme.txt",
	"uninstall.php"
)
foreach ($r in $required) {
	$check = Join-Path $staging $r
	if (-not (Test-Path $check)) {
		throw "Missing required file in package: $r"
	}
}

if (Test-Path $outZip) {
	Remove-Item -Force $outZip
}

Write-Host "Creating $outZip ..."
# Not Compress-Archive: on Windows PowerShell 5.1 it writes backslash paths, which Linux hosts
# unpack as file names instead of folders, so the plugin does not load.
Add-Type -AssemblyName System.IO.Compression
Add-Type -AssemblyName System.IO.Compression.FileSystem
$zip = [System.IO.Compression.ZipFile]::Open($outZip, [System.IO.Compression.ZipArchiveMode]::Create)
try {
	Get-ChildItem -Path $staging -Recurse -Force -File | ForEach-Object {
		$entry = $_.FullName.Substring($stagingParent.Length).TrimStart("\", "/").Replace("\", "/")
		[void][System.IO.Compression.ZipFileExtensions]::CreateEntryFromFile($zip, $_.FullName, $entry)
	}
} finally {
	$zip.Dispose()
}

$size = (Get-Item $outZip).Length
Write-Host ("Done: {0} ({1:N0} bytes)" -f $outZip, $size)

Remove-Item -Recurse -Force $stagingParent
