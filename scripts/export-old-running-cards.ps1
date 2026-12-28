# Exports the old ERP's assembly running cards (ARC_* tables) to CSV for "php artisan assembly:import-old <OutDir>".
# Read-only: every query is a SELECT, run with ApplicationIntent=ReadOnly and READ UNCOMMITTED.
#
#   powershell -NoProfile -ExecutionPolicy Bypass -File scripts\export-old-running-cards.ps1 -Server 'IRN-DC-ERP\FCCTEST,1434' -Database FCC_Unittest -User FCCtest -OutDir storage\app\old-running-cards
#
# Sign-in: Windows sign-in by default; with -User, the password is read from the FCC_OLD_DB_PASSWORD environment variable
# (never put it in this file or on the command line).
param(
    [Parameter(Mandatory = $true)][string]$Server,
    [Parameter(Mandatory = $true)][string]$Database,
    [Parameter(Mandatory = $true)][string]$OutDir,
    [string]$User = ''
)
$ErrorActionPreference = 'Stop'

if ($User) {
    if (-not $env:FCC_OLD_DB_PASSWORD) { throw 'Set the FCC_OLD_DB_PASSWORD environment variable for the SQL sign-in.' }
    $auth = "User ID=$User;Password=$($env:FCC_OLD_DB_PASSWORD)"
} else {
    $auth = 'Integrated Security=SSPI'
}
$connection = "Data Source=$Server;Initial Catalog=$Database;$auth;ApplicationIntent=ReadOnly;Connect Timeout=30"

$queries = [ordered]@{}
foreach ($t in @('ARC_AssemblyRunningCardMaster', 'ARC_MaterialTraceabilityDetails', 'ARC_MaterialTraceabilityAdditional', 'ARC_FactoryAcceptanceTests', 'ARC_PositionCalibration', 'ARC_FunctionalTests', 'ARC_PaintCertification', 'ARC_ACTPaintCertification', 'ARC_WeatherCondition', 'ARC_ATCWeatherCondition', 'ARC_PaintingCoatingReport', 'ARC_ACTPaintingCoatingReport')) { $queries[$t] = "SELECT * FROM [$t]" }

New-Item -ItemType Directory -Force $OutDir | Out-Null
$cn = New-Object System.Data.SqlClient.SqlConnection($connection)
$cn.Open()
try {
    foreach ($name in $queries.Keys) {
        $cmd = $cn.CreateCommand()
        $cmd.CommandTimeout = 600
        $cmd.CommandText = 'SET TRANSACTION ISOLATION LEVEL READ UNCOMMITTED; ' + $queries[$name]
        $table = New-Object System.Data.DataTable
        [void](New-Object System.Data.SqlClient.SqlDataAdapter($cmd)).Fill($table)
        $path = Join-Path $OutDir "$name.csv"
        $columns = @($table.Columns | ForEach-Object { $_.ColumnName })
        if ($table.Rows.Count -gt 0) {
            $table.Rows | Select-Object -Property $columns | Export-Csv -NoTypeInformation -Encoding UTF8 $path
        } else {
            Set-Content -Encoding UTF8 $path ('"' + ($columns -join '","') + '"')
        }
        "$name : $($table.Rows.Count) rows"
    }
} finally {
    $cn.Close()
}
