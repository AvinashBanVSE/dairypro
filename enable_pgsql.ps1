$ini = php -r "echo php_ini_loaded_file();"

(Get-Content $ini) `
    -replace ';extension=pdo_pgsql', 'extension=pdo_pgsql' `
    -replace ';extension=pgsql', 'extension=pgsql' |
    Set-Content $ini

Write-Host "Extensions enabled!"
