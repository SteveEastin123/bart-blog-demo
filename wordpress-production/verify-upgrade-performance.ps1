#Requires -Version 7.2
# Run against the existing local image. No real site or API key is used.
param(
    [ValidateRange(4, 100)][int]$Samples = 20,
    [string]$Subnet = ''
)
$ErrorActionPreference = 'Stop'
$repo = (Resolve-Path "$PSScriptRoot/..").Path
$project = 'ehrman-upgrade-' + [guid]::NewGuid().ToString('N').Substring(0, 12)
$work = Join-Path $repo ".tmp/$project"
$null = New-Item -Type Directory -Path $work
$compose = @('-p', $project, '-f', "$PSScriptRoot/compose.local.yaml")
if ($Subnet) {
    if ($Subnet -notmatch '^10\.\d{1,3}\.\d{1,3}\.0/24$') { throw 'Use a free private 10.x.y.0/24 subnet.' }
    $network = Join-Path $work 'network.json'
    @{networks=@{default=@{ipam=@{config=@(@{subnet=$Subnet})}}}} | ConvertTo-Json -Depth 8 | Set-Content $network
    $compose += @('-f', $network)
}
$variables = @{
    WORDPRESS_PRODUCTION_TEST_BIND = '127.0.0.1'
    WORDPRESS_PRODUCTION_TEST_PORT = '0'
    WORDPRESS_SITE_URL = 'http://127.0.0.1'
    EHRMAN_MIGRATION_ISOLATED = '1'
    EHRMAN_DISCOVERY_POST_SOURCE = 'mysql'
    OPENAI_API_KEY = 'isolated-performance-placeholder'
}
$saved = @{}
function TestDocker([string[]]$Arguments) {
    & docker compose @compose @Arguments
    if ($LASTEXITCODE) { throw "Test container command failed: $($Arguments[0]) $($Arguments[1])" }
}
function Container([string[]]$Arguments) { TestDocker (@('exec', '-T', 'wordpress') + $Arguments) }
function WordPress([string[]]$Arguments) { Container (@('wp', '--allow-root') + $Arguments) }

# Stage complete trees, not overlays. A normal update replaces plugin files without
# resetting the activation flag, running the importer or retaining obsolete files.
$versions = [ordered]@{ legacy='1146739a017aa439a27090f70e4a158abd07f9a7'; previous='01b6c29d46ce8b971d280a8e341553c8e7d6d55a'; current='HEAD' }
$plugin = 'ehrman-blog-discovery'
foreach ($key in $versions.Keys) {
    $revision = $versions[$key]
    git -C $repo archive --format=tar "--output=$work/$key.tar" "${revision}:wordpress-plugin" $plugin
    if ($LASTEXITCODE) { throw "Cannot package $revision. Check that Git history is available." }
}
git -C $repo diff --quiet HEAD -- "wordpress-plugin/$plugin"
if ($LASTEXITCODE) { throw 'The test targets the committed plugin. Review outstanding plugin edits first.' }
function Deploy([string]$Version) {
    TestDocker @('cp', "$work/$Version.tar", "wordpress:/tmp/$Version.tar")
    Container @('tar', '-xf', "/tmp/$Version.tar", '-C', '/tmp')
    Container @('mv', "wp-content/plugins/$plugin", "/tmp/before-$Version")
    Container @('mv', "/tmp/$plugin", "wp-content/plugins/$plugin")
}
function CheckStage([string]$Stage) {
    WordPress @('eval-file', '/tmp/upgrade-check.php', $Stage)
}
$started = $false
try {
    foreach ($key in $variables.Keys) {
        $saved[$key] = [Environment]::GetEnvironmentVariable($key)
        [Environment]::SetEnvironmentVariable($key, $variables[$key])
    }
    Write-Host "Isolated WordPress/MariaDB check: $project"
    $started = $true
    TestDocker @('up', '-d', '--no-build', '--pull', 'never', '--wait', '--wait-timeout', '120')
    Deploy 'legacy'
    WordPress @('core', 'install', '--url=http://127.0.0.1', '--title=Upgrade rehearsal', '--admin_user=upgrade-check', '--admin_email=test@example.test', '--skip-email', '--quiet', "--admin_password=$([guid]::NewGuid().ToString('N'))")
    WordPress @('rewrite', 'structure', '/%postname%/', '--hard')
    WordPress @('plugin', 'activate', $plugin)
    WordPress @('ehrman-discovery', 'install-data', '--data-dir=/opt/ehrman-import')
    foreach ($file in @('database-fingerprint.php', 'upgrade-check.php', 'performance-check.php')) {
        TestDocker @('cp', "$PSScriptRoot/tests/$file", "wordpress:/tmp/$file")
    }
    CheckStage 'legacy'
    foreach ($stage in @('previous', 'current')) {
        Deploy $stage
        CheckStage $stage
    }
    CheckStage 'repeat'
    WordPress @('plugin', 'deactivate', $plugin)
    WordPress @('plugin', 'activate', $plugin)
    CheckStage 'reactivated'
    WordPress @('ehrman-discovery', 'status')
    Container @('mkdir', '-p', 'wp-content/mu-plugins')
    Container @('cp', '/tmp/performance-check.php', 'wp-content/mu-plugins/performance-check.php')
    try {
        WordPress @('eval-file', '/tmp/performance-check.php', "$Samples")
    } catch {
        & docker compose @compose logs --tail=100 wordpress | Select-String 'PHP Fatal error' | Select-Object -Last 3
        throw
    }
} finally {
    try {
        if ($started) { TestDocker @('down', '--volumes', '--timeout', '5') }
    } finally {
        foreach ($key in $saved.Keys) { [Environment]::SetEnvironmentVariable($key, $saved[$key]) }
        foreach ($key in $versions.Keys) { Remove-Item -LiteralPath "$work/$key.tar" -ErrorAction SilentlyContinue }
    }
}
