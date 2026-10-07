<#
    Замер задержек основных эндпоинтов для Windows.
        .\scripts\bench.ps1
        .\scripts\bench.ps1 -Base http://localhost:8080 -Count 20
#>
param(
    [string]$Base = 'http://localhost:8080',
    [int]$Count = 10
)

$paths = @(
    '/api/v1/offers?per_page=20',
    '/api/v1/offers?per_page=20&page=500',
    '/api/v1/offers?per_page=20&paginate=cursor',
    '/api/v1/offers?q=python&per_page=20',
    '/api/v1/offers?bank=nbu&work_mode=remote&per_page=20',
    '/api/v1/offers/facets',
    '/api/v1/offers/map?bbox=69.1,41.2,69.4,41.4&limit=600&fields=minimal',
    '/api/v1/banks',
    '/api/v1/companies'
)

'{0,-8} {1,-8} {2,-8} {3}' -f 'сред', 'мин', 'макс', 'эндпоинт'

foreach ($path in $paths) {
    $times = 1..$Count | ForEach-Object {
        (Measure-Command {
            Invoke-WebRequest -Uri "$Base$path" -Headers @{ Accept = 'application/json' } -UseBasicParsing | Out-Null
        }).TotalMilliseconds
    }

    $stats = $times | Measure-Object -Average -Minimum -Maximum
    '{0,-8:N0} {1,-8:N0} {2,-8:N0} {3}' -f $stats.Average, $stats.Minimum, $stats.Maximum, $path
}
