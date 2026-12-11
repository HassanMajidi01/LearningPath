$ErrorActionPreference = 'Stop'
$base = if ($env:MAJIDI_TEST_URL) { $env:MAJIDI_TEST_URL.TrimEnd('/') } else { 'http://127.0.0.1:8787' }
$paths = @('/', '/shop', '/shop/jozve-hoosh-masnooei-moaleman', '/blog', '/blog/khosh-amadid-majidischool', '/games', '/games/tamrin-farsi-aval', '/login', '/register', '/sitemap.xml', '/rss.xml', '/robots.txt')
$failed = 0
foreach ($path in $paths) {
    try {
        $response = Invoke-WebRequest -Uri ($base + $path) -MaximumRedirection 0 -UseBasicParsing
        if ($response.StatusCode -eq 200) { Write-Output "PASS $path" } else { Write-Output "FAIL $path HTTP $($response.StatusCode)"; $failed++ }
    } catch {
        Write-Output "FAIL $path $($_.Exception.Message)"
        $failed++
    }
}
if ($failed -gt 0) { exit 1 }

