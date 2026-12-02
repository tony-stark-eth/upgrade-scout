<?php

namespace Acme\Legacy;

class ArrayHelper
{
    public static function toPairs($items)
    {
        $pairs = array();
        reset($items);
        while (list($key, $value) = each($items)) {
            $pairs[] = $key . '=' . $value;
        }

        return $pairs;
    }

    public static function square($number)
    {
        return pow($number, 2);
    }

    public static function label($status)
    {
        switch ($status) {
            case 1:
                $label = 'active';
                break;
            case 2:
                $label = 'blocked';
                break;
            default:
                $label = 'unknown';
        }

        return $label;
    }

    public static function unusedHelper()
    {
        return create_function('$a', 'return $a * 2;');
    }
}
