<#
  verifikasi.ps1 - Audit redesign glassmorphism (read-only, TIDAK mengubah file proyek)

#>
param(
    [string]$Root    = (Get-Location).Path,
    [string]$PhpPath = 'C:\xampp\php\php.exe',
    [string]$CssRel  = 'assets/css/main.css'
