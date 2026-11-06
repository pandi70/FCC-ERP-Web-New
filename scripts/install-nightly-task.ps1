# Registers the Windows task that runs the MRP every night at 02:00.
# Run once:  powershell -ExecutionPolicy Bypass -File scripts\install-nightly-task.ps1
# Remove:    Unregister-ScheduledTask -TaskName 'FCC ERP Nightly MRP' -Confirm:$false
$bat = Join-Path $PSScriptRoot 'nightly-mrp.bat'
$action = New-ScheduledTaskAction -Execute 'cmd.exe' -Argument "/c `"$bat`""
$trigger = New-ScheduledTaskTrigger -Daily -At 2:00am
$settings = New-ScheduledTaskSettingsSet -StartWhenAvailable -AllowStartIfOnBatteries -DontStopIfGoingOnBatteries -ExecutionTimeLimit (New-TimeSpan -Hours 1)
Register-ScheduledTask -TaskName 'FCC ERP Nightly MRP' -Action $action -Trigger $trigger -Settings $settings -Description 'Runs php artisan mrp:run for the FCC ERP' -Force | Out-Null
Write-Host "Done. Next run: $((Get-ScheduledTaskInfo -TaskName 'FCC ERP Nightly MRP').NextRunTime)"
