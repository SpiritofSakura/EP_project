<?php
declare(strict_types=1);

function loadEnv(string $path): void
{
    if(!is_readable($path)){
        return;
    }
    
    $lines = file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    if($lines === false){
        return;
    }
    
    foreach ($lines as $line){
        $line = trim($line);
        if ($line === '' || str_starts_with($line, '#') || !str_contains($line, '=')) {
            continue;
        }
        
        [$name, $value] = explode('=',$line,2);
        $name = trim($name);
        $value = trim($value);
        
        if (strlen($value) >=2){
            $first = $value[0];
            $last = $value[strlen($value)-1];
            if(($first === '"' && $last === '"') || ($first === "'" && $last == "'")){
                $value = substr($value, 1, -1);
            }
        }
        
        if ($name !== '' && !array_key_exists($name, $_ENV)) {
            // Sočasne zahteve Apache si delijo okolje procesa, zato pišemo le v $_ENV.
            $systemValue = getenv($name);
            $_ENV[$name] = $systemValue === false ? $value : $systemValue;
        }
    }
}

