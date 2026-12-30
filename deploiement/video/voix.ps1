param([string]$Json, [string]$Dossier)
# Synthétise chaque réplique en WAV avec la voix française installée.
Add-Type -AssemblyName System.Speech
$repliques = Get-Content -Raw -Encoding UTF8 $Json | ConvertFrom-Json
$s = New-Object System.Speech.Synthesis.SpeechSynthesizer
$s.SelectVoice('Microsoft Hortense Desktop')
$s.Rate = 0
$format = New-Object System.Speech.AudioFormat.SpeechAudioFormatInfo(44100, [System.Speech.AudioFormat.AudioBitsPerSample]::Sixteen, [System.Speech.AudioFormat.AudioChannel]::Mono)
foreach ($r in $repliques) {
    $chemin = Join-Path $Dossier ($r.id + '.wav')
    $s.SetOutputToWaveFile($chemin, $format)
    $s.Speak($r.voix)
}
$s.SetOutputToNull()
$s.Dispose()
'ok'
