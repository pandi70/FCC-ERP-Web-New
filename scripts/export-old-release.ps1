# Exports the old ERP's Product Release data and invoice despatches to CSV for "php artisan release:import-old <OutDir>".
# Read-only: every query is a SELECT, run with ApplicationIntent=ReadOnly and READ UNCOMMITTED.
#
#   powershell -NoProfile -ExecutionPolicy Bypass -File scripts\export-old-release.ps1 -Server 'IRN-DC-ERP\FCCTEST' -Database <old database> -OutDir storage\app\old-release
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

$queries = [ordered]@{
    'SHI_FGtoShipDays'       = 'SELECT OrderType, FGtoPack, PacktoShip FROM SHI_FGtoShipDays'
    'SHI_ShipmentLot'        = 'SELECT WoNum, SerialNum, LotNum, UpdatedBy, UpdatedDate FROM SHI_ShipmentLot'
    'SHI_MS6CRescheduleDate' = 'SELECT WoNum, SerialNum, MS6CDate, UpdatedBy, UpdatedDate FROM SHI_MS6CRescheduleDate'
    'Despatches'             = "SELECT i.invoiceno, d.itemno, i.invoicedate, i.shipmentdate, i.Are1no, d.oano, d.woserialnum, d.qty, ISNULL(r.retqty, 0) AS retqty
                                FROM invoice i INNER JOIN invoicedetails d ON d.invoiceno = i.invoiceno
                                LEFT JOIN (SELECT m.invoiceno, sd.itemno, SUM(sd.qty) AS retqty FROM salesretmaster m INNER JOIN salesretdetails sd ON sd.srnum = m.srnum GROUP BY m.invoiceno, sd.itemno) r
                                  ON r.invoiceno = d.invoiceno AND r.itemno = d.itemno
                                WHERE ISNULL(d.woserialnum, '') <> ''"
    'SerialDespatch'         = 'SELECT WONum, SerialNum, ISNULL(despatchqty, 0) AS despatchqty FROM WODetails'
    'ShipmentDays'           = 'SELECT Serialnum, ISNULL(ShipmentMS6, 0) AS ShipmentMS6 FROM PlnManufacturingSchedule'
}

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
