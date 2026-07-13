<?php
namespace CMSMS\CLI;

final class Utils
{
    protected function __construct() {}

    public static function url_exists( $url )
    {
        $ch = curl_init($url);
        curl_setopt($ch, CURLOPT_NOBODY, true); // set to HEAD request
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true); // don't output the response
        curl_exec($ch);
        $valid = trim(curl_getinfo($ch, CURLINFO_HTTP_CODE)); // convert to string.
        curl_close($ch);

        if( $valid[0] == '2' || $valid[0] == 3 ) return TRUE;
    }
} // class