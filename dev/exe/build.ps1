# Builds MILICMS调试器.exe and copies it to ..\..\cms, replacing the old one.
# From the project root:  powershell -NoProfile -ExecutionPolicy Bypass -File dev\exe\build.ps1
# Build files go to the target-dir of .cargo\config.toml, outside the project.
Push-Location $PSScriptRoot
try {
    cargo build --release
    if ($LASTEXITCODE -ne 0) { exit $LASTEXITCODE }
    $target = (cargo metadata --format-version 1 --no-deps | ConvertFrom-Json).target_directory
    $built = Join-Path $target 'x86_64-pc-windows-msvc\release\cms-debugger.exe'
    $exe = Join-Path (Join-Path (Split-Path $PSScriptRoot) '..\cms') 'MILICMS调试器.exe'
    try {
        Copy-Item $built $exe -Force -ErrorAction Stop
    } catch {
        # Windows locks a running exe: it has to be closed first.
        Write-Host "没能覆盖 ${exe}：$($_.Exception.Message)"
        Write-Host '如果 MILICMS 调试器正在运行，请先在托盘菜单里点“关闭程序”，再运行一次。'
        exit 1
    }
    Write-Host "已更新 $exe"
    # Before v1.4 it was named CMS调试器.exe: the old copy goes, so the folder has one debugger.
    $old = Join-Path (Split-Path $exe) 'CMS调试器.exe'
    if (Test-Path $old) {
        try {
            Remove-Item $old -Force -ErrorAction Stop
            Write-Host "已删除旧的 $old"
        } catch {
            Write-Host "没能删除旧的 ${old}：它可能还在运行，在托盘菜单里关闭它以后再删掉。"
        }
    }
} finally {
    Pop-Location
}

