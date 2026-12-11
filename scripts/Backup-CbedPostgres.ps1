[CmdletBinding()]
param(
    [Parameter(Mandatory)]
    [string]$BackupDirectory,

    [ValidatePattern('^cbed(?:_[a-z0-9_]+)?$')]
    [string]$Schema = 'cbed',

    [ValidatePattern('^[a-z_][a-z0-9_]*$')]
    [string]$DatabaseRole
)

$ErrorActionPreference = 'Stop'
if (!$env:PGHOST -or !$env:PGDATABASE -or !$env:PGUSER -or !$env:PGSSLROOTCERT -or
    $env:PGSSLMODE -ne 'verify-full' -or !(Test-Path -LiteralPath $env:PGSSLROOTCERT -PathType Leaf)) {
    throw 'Set PGHOST, PGDATABASE, PGUSER, PGSSLMODE=verify-full and PGSSLROOTCERT before starting a backup.'
}

Get-Command pg_dump, pg_restore -ErrorAction Stop | Out-Null
[IO.Directory]::CreateDirectory($BackupDirectory) | Out-Null
$stamp = [DateTimeOffset]::UtcNow.ToString('yyyyMMdd-HHmmssfff')
$destination = Join-Path $BackupDirectory "$Schema-$stamp.dump"
$temporary = "$destination.partial"
if ((Test-Path -LiteralPath $temporary) -or (Test-Path -LiteralPath $destination)) {
    throw 'A backup with the same timestamp already exists.'
}

try {
    $dumpArguments = @('--format=custom', '--no-owner', '--no-privileges', "--schema=$Schema", "--file=$temporary", '--no-password')
    if ($DatabaseRole) { $dumpArguments += "--role=$DatabaseRole" }
    pg_dump @dumpArguments
    if ($LASTEXITCODE -ne 0) { throw "pg_dump failed with exit code $LASTEXITCODE." }

    pg_restore --list $temporary | Out-Null
    if ($LASTEXITCODE -ne 0) { throw "pg_restore could not validate the archive catalog." }

    Move-Item -LiteralPath $temporary -Destination $destination
    Get-FileHash -LiteralPath $destination -Algorithm SHA256
} finally {
    if (Test-Path -LiteralPath $temporary) { Remove-Item -LiteralPath $temporary }
}
