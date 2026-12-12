<#
.SYNOPSIS
  Demo E-01 HTTP (konkurensi persetujuan) untuk GradPath.
  Dua permintaan POST /pengajuans/{id}/setujui dikirim bersamaan ke slot terakhir Dr. Hendra.
  Hasil benar: satu HTTP 200, satu HTTP 409 (KUOTA_PENUH), kuota akhir 5/5.

.NOTES
  - Jalankan di Windows PowerShell 5.1+.
  - Server HARUS Apache Laragon (bukan php artisan serve) agar paralel nyata.
  - Pakai akun demo seeder saja. Jalankan setelah: php artisan migrate:fresh --seed
#>
[CmdletBinding()]
param(
  [string]$BaseUrl = "http://gradpath.test/public",
  [string]$DosenNama = "Dr. Hendra",
  [string]$Password = "password",
  [string]$EmailA = "kaprodi@gradpath.test",
  [string]$EmailB = "kaprodi@gradpath.test",
  [int]$DelaySeconds = 5
)

$ErrorActionPreference = "Stop"

function Invoke-GradPathJson {
  param(
    [string]$Method,
    [string]$Url,
    [string]$Token,
    [hashtable]$Body
  )
  $headers = @{ "Accept" = "application/json" }
  if ($Token) { $headers["Authorization"] = "Bearer $Token" }
  $params = @{
    Method      = $Method
    Uri         = $Url
    Headers     = $headers
    ContentType = "application/json"
    UseBasicParsing = $true
  }
  if ($Body) { $params["Body"] = ($Body | ConvertTo-Json -Compress) }
  try {
    $resp = Invoke-WebRequest @params
    $json = $null
    try { $json = $resp.Content | ConvertFrom-Json } catch { }
    return [pscustomobject]@{ StatusCode = [int]$resp.StatusCode; Json = $json; Raw = $resp.Content }
  } catch {
    $ex = $_.Exception
    $status = $null
    $raw = $null
    if ($ex.Response) {
      try { $status = [int]$ex.Response.StatusCode } catch { }
      try {
        $sr = New-Object System.IO.StreamReader($ex.Response.GetResponseStream())
        $raw = $sr.ReadToEnd()
        $sr.Close()
      } catch { }
    }
    $json = $null
    if ($raw) { try { $json = $raw | ConvertFrom-Json } catch { } }
    return [pscustomobject]@{ StatusCode = $status; Json = $json; Raw = $raw }
  }
}

function Get-JsonProp {
  param($Obj, [string]$Name)
  if ($null -eq $Obj) { return $null }
  $p = $Obj.PSObject.Properties[$Name]
  if ($null -ne $p) { return $p.Value }
  return $null
}

function Login-Token {
  param([string]$Email)
  $r = Invoke-GradPathJson -Method POST -Url "$BaseUrl/api/login" -Body @{ email = $Email; password = $Password }
  if ($r.StatusCode -ne 200) {
    $msg = $null
    if ($r.Json) { $msg = Get-JsonProp $r.Json 'message' }
    throw "Login gagal untuk $Email (HTTP $($r.StatusCode)) $msg. $($r.Raw)"
  }
  $token = $r.Json.data.token
  if (-not $token) { throw "Token tidak ditemukan pada respons login $Email." }
  return $token
}

Write-Host "=== GradPath Demo E-01 (HTTP, konkurensi persetujuan) ===" -ForegroundColor Cyan
Write-Host "Base URL : $BaseUrl"
Write-Host "Server   : HARUS Apache Laragon (bukan php artisan serve)"
Write-Host ""

# 1. Login dua aktor
Write-Host "[1] Login aktor..." -ForegroundColor Yellow
$tokenA = Login-Token -Email $EmailA
$tokenB = Login-Token -Email $EmailB
Write-Host "    A: $EmailA (OK)"
Write-Host "    B: $EmailB (OK)"

# 2. Ambil dosen target
Write-Host "[2] Ambil data dosen '$DosenNama'..." -ForegroundColor Yellow
$dosensResp = Invoke-GradPathJson -Method GET -Url "$BaseUrl/api/dosens" -Token $tokenA
if ($dosensResp.StatusCode -ne 200) { throw "Gagal ambil dosen: HTTP $($dosensResp.StatusCode) $($dosensResp.Raw)" }
$dosen = @($dosensResp.Json.data | Where-Object { $_.nama -eq $DosenNama }) | Select-Object -First 1
if (-not $dosen) { throw "Dosen '$DosenNama' tidak ditemukan. Pastikan seeder sudah dijalankan." }
$dosenId = [int]$dosen.id
$kuota = [int]$dosen.kuota
$terisi = [int]$dosen.terisi
$sisa = [int]$dosen.sisa_kuota
Write-Host ("    Dosen: {0} (id={1}) kuota={2} terisi={3} sisa={4}" -f $dosen.nama, $dosenId, $kuota, $terisi, $sisa)

if ($sisa -ne 1) {
  Write-Host "    [PERINGATAN] Sisa kuota bukan 1. Demo E-01 paling jelas saat sisa kuota = 1." -ForegroundColor DarkYellow
  Write-Host "    Jalankan dulu: php artisan migrate:fresh --seed" -ForegroundColor DarkYellow
}

# 3. Ambil 2 pengajuan diajukan untuk dosen ini
Write-Host "[3] Ambil pengajuan berstatus 'diajukan' untuk dosen ini..." -ForegroundColor Yellow
$pengResp = Invoke-GradPathJson -Method GET -Url "$BaseUrl/api/pengajuans?status=diajukan" -Token $tokenA
if ($pengResp.StatusCode -ne 200) { throw "Gagal ambil pengajuan: HTTP $($pengResp.StatusCode) $($pengResp.Raw)" }
$targets = @($pengResp.Json.data | Where-Object { [int]$_.dosen.id -eq $dosenId } | Select-Object -First 2)
if ($targets.Count -lt 2) {
  throw "Data belum siap: butuh 2 pengajuan 'diajukan' untuk $DosenNama, ditemukan $($targets.Count). Jalankan: php artisan migrate:fresh --seed"
}
$p1 = $targets[0]
$p2 = $targets[1]
Write-Host ("    Target A: pengajuan #{0} ({1})" -f $p1.id, $p1.mahasiswa.nama)
Write-Host ("    Target B: pengajuan #{0} ({1})" -f $p2.id, $p2.mahasiswa.nama)

# 4. Siapkan worker (job) untuk dua permintaan paralel
Write-Host "[4] Siapkan 2 permintaan paralel (Start-Job, proses terpisah)..." -ForegroundColor Yellow
$startAt = (Get-Date).ToUniversalTime().AddSeconds($DelaySeconds)
$startAtIso = $startAt.ToString("o")
Write-Host "    Waktu mulai bersama (UTC): $startAtIso (delay $DelaySeconds detik)"

$worker = {
  param($BaseUrl, $Token, $PengajuanId, $StartAtIso)
  $result = [ordered]@{
    pengajuan_id = $PengajuanId
    status_code  = $null
    code         = $null
    message      = $null
    sent_at_utc  = $null
    error        = $null
  }
  try {
    $startAt = [DateTimeOffset]::Parse($StartAtIso).UtcDateTime
    $now = [DateTime]::UtcNow
    $ms = [int]($startAt - $now).TotalMilliseconds
    if ($ms -gt 0) { Start-Sleep -Milliseconds $ms }

    $sentAt = [DateTime]::UtcNow
    $result.sent_at_utc = $sentAt.ToString("o")

    $headers = @{ "Accept" = "application/json"; "Authorization" = "Bearer $Token" }
    $url = "$BaseUrl/api/pengajuans/$PengajuanId/setujui"
    try {
      $resp = Invoke-WebRequest -Method POST -Uri $url -Headers $headers -ContentType "application/json" -UseBasicParsing
      $result.status_code = [int]$resp.StatusCode
      $raw = $resp.Content
    } catch {
      $ex = $_.Exception
      $raw = $null
      if ($ex.Response) {
        try { $result.status_code = [int]$ex.Response.StatusCode } catch { }
        try {
          $sr = New-Object System.IO.StreamReader($ex.Response.GetResponseStream())
          $raw = $sr.ReadToEnd()
          $sr.Close()
        } catch { }
      }
      if (-not $result.status_code) { throw }
    }
    if ($raw) {
      try {
        $j = $raw | ConvertFrom-Json
        $pCode = $j.PSObject.Properties['code']; if ($pCode) { $result.code = $pCode.Value }
        $pMsg = $j.PSObject.Properties['message']; if ($pMsg) { $result.message = $pMsg.Value }
        $pData = $j.PSObject.Properties['data']
        if ($pData -and $pData.Value) {
          $pStatus = $pData.Value.PSObject.Properties['status']
          if ($pStatus) { $result.data_status = $pStatus.Value }
        }
      } catch { $result.raw = $raw }
    }
  } catch {
    $result.error = $_.Exception.Message
  }
  return [pscustomobject]$result
}

$jobA = Start-Job -ScriptBlock $worker -ArgumentList $BaseUrl, $tokenA, ([int]$p1.id), $startAtIso
$jobB = Start-Job -ScriptBlock $worker -ArgumentList $BaseUrl, $tokenB, ([int]$p2.id), $startAtIso

Write-Host "[5] Menunggu kedua job selesai..." -ForegroundColor Yellow
$null = Wait-Job -Job @($jobA, $jobB)
$outA = Receive-Job -Job $jobA
$outB = Receive-Job -Job $jobB
Remove-Job -Job @($jobA, $jobB) -Force

# 5. Tampilkan hasil
Write-Host ""
Write-Host "=== HASIL ===" -ForegroundColor Cyan
function Show-Result($label, $r) {
  $code = $r.code
  $msg = $r.message
  $sent = $r.sent_at_utc
  $err = $r.error
  Write-Host ("{0}: HTTP {1}  code={2}  message={3}" -f $label, $r.status_code, $code, $msg)
  Write-Host ("    pengajuan_id={0}  sent_at_utc={1}" -f $r.pengajuan_id, $sent)
  if ($err) { Write-Host ("    error={0}" -f $err) -ForegroundColor Red }
}
Show-Result "A" $outA
Show-Result "B" $outB

# 6. Selisih waktu kirim
try {
  $tA = [DateTimeOffset]::Parse($outA.sent_at_utc).UtcDateTime
  $tB = [DateTimeOffset]::Parse($outB.sent_at_utc).UtcDateTime
  $deltaMs = [Math]::Abs(($tA - $tB).TotalMilliseconds)
  Write-Host ("Selisih waktu kirim: {0:N2} ms" -f $deltaMs)
} catch {
  Write-Host "Selisih waktu kirim: (tidak bisa dihitung)"
}

# 7. Cek kuota akhir
Write-Host ""
Write-Host "[6] Cek kuota akhir dosen..." -ForegroundColor Yellow
$dosensAfter = Invoke-GradPathJson -Method GET -Url "$BaseUrl/api/dosens" -Token $tokenA
$dosenAfter = @($dosensAfter.Json.data | Where-Object { [int]$_.id -eq $dosenId }) | Select-Object -First 1
$terisiAfter = [int]$dosenAfter.terisi
$kuotaAfter = [int]$dosenAfter.kuota
$sisaAfter = [int]$dosenAfter.sisa_kuota
Write-Host ("    Kuota sesudah: {0} / {1} (sisa {2})" -f $terisiAfter, $kuotaAfter, $sisaAfter)

# 8. Cek status kedua pengajuan
$detail1 = Invoke-GradPathJson -Method GET -Url "$BaseUrl/api/pengajuans/$($p1.id)" -Token $tokenA
$detail2 = Invoke-GradPathJson -Method GET -Url "$BaseUrl/api/pengajuans/$($p2.id)" -Token $tokenA
$s1 = $null; $s2 = $null
if ($detail1.Json -and $detail1.Json.data) { $s1 = $detail1.Json.data.status }
if ($detail2.Json -and $detail2.Json.data) { $s2 = $detail2.Json.data.status }
Write-Host ("    Status pengajuan #{0}: {1}" -f $p1.id, $s1)
Write-Host ("    Status pengajuan #{0}: {1}" -f $p2.id, $s2)

# 9. Evaluasi
$codes = @([int]$outA.status_code, [int]$outB.status_code) | Sort-Object
$has200 = ($codes -contains 200)
$has409 = ($codes -contains 409)
$quotaOk = ($terisiAfter -eq $kuotaAfter -and $terisiAfter -eq 5)
$oneApprovedOneRejected = (($s1 -eq 'disetujui' -and $s2 -eq 'diajukan') -or ($s1 -eq 'diajukan' -and $s2 -eq 'disetujui'))

Write-Host ""
if ($has200 -and $has409 -and $quotaOk -and $oneApprovedOneRejected) {
  Write-Host "LULUS: satu 200, satu 409, kuota akhir $terisiAfter/$kuotaAfter, tepat satu pengajuan disetujui." -ForegroundColor Green
  exit 0
} else {
  Write-Host "GAGAL / PERLU CEK:" -ForegroundColor Red
  Write-Host ("  has200={0} has409={1} quotaOk={2} oneApprovedOneRejected={3}" -f $has200, $has409, $quotaOk, $oneApprovedOneRejected)
  Write-Host "  Catatan: kalau keduanya 200 atau keduanya lolos status, berarti race condition tidak tertahan di jalur ini."
  Write-Host "  Kalau muncul 401/419/422/500, salin output ini untuk investigasi."
  exit 1
}
