[CmdletBinding()]
param(
    [Parameter(Mandatory = $true)]
    [string] $LanIp,

    [string] $StateDirectory = (Join-Path $env:LOCALAPPDATA 'TaskBuddy\phase-9b')
)

$ErrorActionPreference = 'Stop'
$address = $null
if (! [Net.IPAddress]::TryParse($LanIp, [ref] $address) -or
    $address.AddressFamily -ne [Net.Sockets.AddressFamily]::InterNetwork -or
    $address.ToString() -cne $LanIp) {
    throw 'Provide the current Windows LAN IPv4 address in dotted decimal form.'
}
$octets = $address.GetAddressBytes()
if ($octets[0] -ne 10 -and ! ($octets[0] -eq 172 -and $octets[1] -ge 16 -and $octets[1] -le 31) -and
    ! ($octets[0] -eq 192 -and $octets[1] -eq 168)) {
    throw 'The HTTPS certificate must identify a private LAN IPv4 address.'
}
$assigned = foreach ($adapter in [Net.NetworkInformation.NetworkInterface]::GetAllNetworkInterfaces()) {
    foreach ($unicast in $adapter.GetIPProperties().UnicastAddresses) {
        $unicast.Address.ToString()
    }
}
if ($assigned -notcontains $LanIp) {
    throw 'That IPv4 address is not currently assigned to this computer.'
}

$repository = (Resolve-Path -LiteralPath (Join-Path $PSScriptRoot '..\..')).Path.TrimEnd('\', '/')
$state = $ExecutionContext.SessionState.Path.GetUnresolvedProviderPathFromPSPath($StateDirectory).TrimEnd('\', '/')
if ($state -eq $repository -or $state.StartsWith($repository + '\', [StringComparison]::OrdinalIgnoreCase)) {
    throw 'Choose a TLS state directory outside the TaskBuddy repository.'
}

$openssl = Join-Path $env:SystemDrive 'xampp\apache\bin\openssl.exe'
if (! (Test-Path -LiteralPath $openssl -PathType Leaf)) {
    $openssl = (Get-Command openssl.exe -ErrorAction Stop).Source
}
$newState = ! (Test-Path -LiteralPath $state)
New-Item -ItemType Directory -Path $state -Force | Out-Null
if (((Get-Item -LiteralPath $state).Attributes -band [IO.FileAttributes]::ReparsePoint) -ne 0) {
    throw 'Choose a regular directory for TLS state.'
}
if ($newState) {
    $acl = New-Object Security.AccessControl.DirectorySecurity
    $acl.SetAccessRuleProtection($true, $false)
    $owner = [Security.Principal.WindowsIdentity]::GetCurrent().User
    $system = [Security.Principal.SecurityIdentifier]::new('S-1-5-18')
    $administrators = [Security.Principal.SecurityIdentifier]::new('S-1-5-32-544')
    foreach ($principal in @($owner, $system, $administrators)) {
        $acl.AddAccessRule([Security.AccessControl.FileSystemAccessRule]::new(
            $principal, 'FullControl', 'ContainerInherit,ObjectInherit', 'None', 'Allow'
        ))
    }
    Set-Acl -LiteralPath $state -AclObject $acl
}

function Invoke-OpenSsl([string[]] $Options) {
    $ErrorActionPreference = 'Continue'
    $messages = & $openssl @Options 2>&1
    if ($LASTEXITCODE -ne 0) {
        throw "OpenSSL $($Options[0]) failed. Check the local certificate paths and OpenSSL installation."
    }
    $messages | Where-Object { $_ -is [string] }
}

$caKey = Join-Path $state 'ca.key'
$caCertificate = Join-Path $state 'ca.pem'
$serverKey = Join-Path $state 'server.key'
$serverCertificate = Join-Path $state 'server.pem'
$proxyKey = Join-Path $state 'proxy.key'
$caKeyExists = Test-Path -LiteralPath $caKey -PathType Leaf
$caCertificateExists = Test-Path -LiteralPath $caCertificate -PathType Leaf
if ($caKeyExists -ne $caCertificateExists) {
    throw 'The local CA is incomplete. Restore its original key and certificate or choose a new state directory.'
}

$stage = Join-Path $state ('issuance-' + [guid]::NewGuid().ToString('N'))
New-Item -ItemType Directory -Path $stage | Out-Null
$config = Join-Path $stage 'openssl.cnf'
@"
[req]
prompt = no
distinguished_name = subject

[subject]
CN = TaskBuddy Phase 9B Local CA

[ca]
basicConstraints = critical,CA:TRUE,pathlen:0
keyUsage = critical,keyCertSign,cRLSign
subjectKeyIdentifier = hash

[server]
basicConstraints = critical,CA:FALSE
keyUsage = critical,digitalSignature,keyEncipherment
extendedKeyUsage = serverAuth
subjectAltName = IP:$LanIp
subjectKeyIdentifier = hash
authorityKeyIdentifier = keyid,issuer
"@ | Set-Content -LiteralPath $config -Encoding Ascii

try {
    if (! $caKeyExists) {
        $newCaKey = Join-Path $stage 'ca.key'
        $newCaCertificate = Join-Path $stage 'ca.pem'
        Invoke-OpenSsl @('req','-new','-x509','-newkey','rsa:3072','-nodes','-sha256','-days','1825',
            '-config',$config,'-extensions','ca','-keyout',$newCaKey,'-out',$newCaCertificate) | Out-Null
        Move-Item -LiteralPath $newCaKey -Destination $caKey
        Move-Item -LiteralPath $newCaCertificate -Destination $caCertificate
    }

    $newKey = Join-Path $stage 'server.key'
    $newCertificate = Join-Path $stage 'server.pem'
    $request = Join-Path $stage 'server.csr'
    $serial = '0x' + [guid]::NewGuid().ToString('N')
    Invoke-OpenSsl @('req','-new','-newkey','rsa:2048','-nodes','-sha256','-config',$config,
        '-subj',"/CN=$LanIp",'-keyout',$newKey,'-out',$request) | Out-Null
    Invoke-OpenSsl @('x509','-req','-in',$request,'-CA',$caCertificate,'-CAkey',$caKey,
        '-set_serial',$serial,'-days','90','-sha256','-extfile',$config,'-extensions','server','-out',$newCertificate) | Out-Null
    Invoke-OpenSsl @('verify','-purpose','sslserver','-verify_ip',$LanIp,'-CAfile',$caCertificate,$newCertificate) | Out-Null
    Move-Item -LiteralPath $newKey -Destination $serverKey -Force
    Move-Item -LiteralPath $newCertificate -Destination $serverCertificate -Force

    if (! (Test-Path -LiteralPath $proxyKey -PathType Leaf)) {
        $bytes = New-Object byte[] 32
        $random = [Security.Cryptography.RandomNumberGenerator]::Create()
        try {
            $random.GetBytes($bytes)
        } finally {
            $random.Dispose()
        }
        $hex = [BitConverter]::ToString($bytes).Replace('-', '').ToLowerInvariant()
        [IO.File]::WriteAllText($proxyKey, $hex, [Text.Encoding]::ASCII)
    }

    Write-Output "Verified server certificate with IP SAN $LanIp."
    Write-Output "Public CA PEM: $caCertificate"
    Invoke-OpenSsl @('x509','-in',$serverCertificate,'-noout','-dates')
} finally {
    $resolvedStage = (Resolve-Path -LiteralPath $stage).Path
    if ((Split-Path -Parent $resolvedStage) -eq $state -and (Split-Path -Leaf $resolvedStage) -match '^issuance-[0-9a-f]{32}$') {
        Remove-Item -LiteralPath $resolvedStage -Recurse -Force
    }
}
