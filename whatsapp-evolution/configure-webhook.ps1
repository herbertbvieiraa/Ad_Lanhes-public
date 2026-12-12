$ErrorActionPreference = 'Stop'

$settingsPath = Join-Path $PSScriptRoot '.env'
if (-not (Test-Path $settingsPath)) {
    throw 'Crie whatsapp-evolution\.env a partir de .env.example e configure os valores antes de continuar.'
}

$settings = @{}
foreach ($line in Get-Content -LiteralPath $settingsPath) {
    if ($line -match '^\s*([^#=]+?)\s*=\s*(.*?)\s*$') {
        $settings[$matches[1].Trim()] = $matches[2].Trim()
    }
}

foreach ($key in @('EVOLUTION_API_KEY', 'WHATSAPP_WEBHOOK_TOKEN', 'SITE_URL', 'INSTANCE_NAME')) {
    if (-not $settings.ContainsKey($key) -or [string]::IsNullOrWhiteSpace($settings[$key]) -or $settings[$key] -like 'replace-*') {
        throw "Configure $key no arquivo whatsapp-evolution\.env."
    }
}

$siteUri = $null
if (-not [Uri]::TryCreate($settings['SITE_URL'], [UriKind]::Absolute, [ref]$siteUri) -or $siteUri.Scheme -ne 'https') {
    throw 'SITE_URL precisa ser a URL HTTPS pública do site.'
}
if ($settings['INSTANCE_NAME'] -notmatch '^[A-Za-z0-9._-]{1,64}$') {
    throw 'INSTANCE_NAME contém caracteres inválidos.'
}

$payload = @{
    webhook = @{
        enabled = $true
        url = $settings['SITE_URL'].TrimEnd('/') + '/api.php?action=whatsapp-webhook'
        headers = @{
            'X-Webhook-Token' = $settings['WHATSAPP_WEBHOOK_TOKEN']
        }
        byEvents = $false
        base64 = $false
        events = @('MESSAGES_UPSERT')
    }
} | ConvertTo-Json -Depth 6

$instance = [Uri]::EscapeDataString($settings['INSTANCE_NAME'])
$uri = "http://localhost:8080/webhook/set/$instance"
try {
    $null = Invoke-RestMethod -Uri $uri -Method Post -Headers @{
        apikey = $settings['EVOLUTION_API_KEY']
    } -ContentType 'application/json' -Body $payload -TimeoutSec 20
} catch {
    throw "Não foi possível configurar o webhook. Confirme que a Evolution API está ativa e que a instância '$($settings['INSTANCE_NAME'])' já existe. $($_.Exception.Message)"
}

Write-Host "Webhook configurado para a instância '$($settings['INSTANCE_NAME'])'."
Write-Host 'O token não foi exibido. Configure o mesmo WHATSAPP_WEBHOOK_TOKEN nas variáveis Production do Vercel.'
