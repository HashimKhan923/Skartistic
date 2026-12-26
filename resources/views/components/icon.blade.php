@props(["name", "size" => 20, "stroke" => 1.8, "class" => ""])
{{ \App\Support\Icons::svg($name, $size, (float) $stroke, $class) }}
