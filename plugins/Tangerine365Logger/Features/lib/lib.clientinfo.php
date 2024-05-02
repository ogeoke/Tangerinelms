<?php

/*
 * Tangerine365 - The E-Learning Suite
 *
 * Copyright (c) 2024 (Tangerine365)
 * https://www.tangerine365.com
 * License https://www.gnu.org/licenses/old-licenses/gpl-2.0.txt
 *
 */


class ClientInfo
{
    /**
    * Get requestor IP information
    *
    * @return array
    */
	public static function ipInfo()
	{
        $ip = self::getRealIP();
        if($ip == '127.0.0.1'){
            $ip = '';
        }

        $xmlData = @simplexml_load_file("http://www.geoplugin.net/xml.gp?ip=" . $ip);

        $data['country'] = (string)@$xmlData->geoplugin_countryName;
        $data['countryCode'] = (string)@$xmlData->geoplugin_countryCode;
        $data['city'] = (string)@$xmlData->geoplugin_city;
        $data['longitude'] = (string)@$xmlData->geoplugin_longitude;
        $data['latitude'] = (string)@$xmlData->geoplugin_latitude;
        $data['ip'] = !empty($ip) ? $ip : (string)@$xmlData->geoplugin_request;
        $data['time'] = date('Y-m-d h:i:s A');
        if(empty($data['ip'])){
            $data['ip'] = self::getRealIP();
        }

        return $data;
    }

    /**
    * Get requestor operating system information
    *
    * @return array
    */
	public static function osBrowser(){
        $userAgent = $_SERVER['HTTP_USER_AGENT'];
        $osPlatform = "Unknown OS Platform";
        $osArray = array(
            '/windows nt 10/i' => 'Windows 10',
            '/windows nt 6.3/i' => 'Windows 8.1',
            '/windows nt 6.2/i' => 'Windows 8',
            '/windows nt 6.1/i' => 'Windows 7',
            '/windows nt 6.0/i' => 'Windows Vista',
            '/windows nt 5.2/i' => 'Windows Server 2003/XP x64',
            '/windows nt 5.1/i' => 'Windows XP',
            '/windows xp/i' => 'Windows XP',
            '/windows nt 5.0/i' => 'Windows 2000',
            '/windows me/i' => 'Windows ME',
            '/win98/i' => 'Windows 98',
            '/win95/i' => 'Windows 95',
            '/win16/i' => 'Windows 3.11',
            '/macintosh|mac os x/i' => 'Mac OS X',
            '/mac_powerpc/i' => 'Mac OS 9',
            '/linux/i' => 'Linux',
            '/ubuntu/i' => 'Ubuntu',
            '/iphone/i' => 'iPhone',
            '/ipod/i' => 'iPod',
            '/ipad/i' => 'iPad',
            '/android/i' => 'Android',
            '/blackberry/i' => 'BlackBerry',
            '/webos/i' => 'Mobile'
        );
        foreach ($osArray as $regex => $value) {
            if (preg_match($regex, $userAgent)) {
                $osPlatform = $value;
            }
        }
        $browser = "Unknown Browser";
        $browserArray = array(
            '/msie/i' => 'Internet Explorer',
            '/firefox/i' => 'Firefox',
            '/safari/i' => 'Safari',
            '/chrome/i' => 'Chrome',
            '/edge/i' => 'Edge',
            '/opera/i' => 'Opera',
            '/netscape/i' => 'Netscape',
            '/maxthon/i' => 'Maxthon',
            '/konqueror/i' => 'Konqueror',
            '/mobile/i' => 'Handheld Browser'
        );
        foreach ($browserArray as $regex => $value) {
            if (preg_match($regex, $userAgent)) {
                $browser = $value;
            }
        }

        $data['osplatform'] = $osPlatform;
        $data['browser'] = $browser;

        return $data;
	}

	public static function getRealIP()
	{
        $headers = [
            'HTTP_CLIENT_IP',
            'HTTP_X_FORWARDED_FOR',
            'HTTP_X_FORWARDED',
            'HTTP_FORWARDED_FOR',
            'HTTP_FORWARDED',
            'REMOTE_ADDR',
        ];
		// Loop through the headers and return the first non-empty value
        foreach ($headers as $header) {
            if (isset($_SERVER[$header]) && !empty($_SERVER[$header])) {
                // If the IP address is in IPv6 format, convert it to IPv4 format
                $ip = $_SERVER[$header];
                if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6)) {
                    $ip = inet_ntop(inet_pton($ip));
                }
                if ($ip == '::1') {
                    $ip = '127.0.0.1';
                }
                return $ip;
            }
        }
        // If no valid IP found, return localhost
        return '127.0.0.1';

	}

    public static function getClientInfo(){
        $ipInfo = self::ipInfo();
        $browserInfo = self::osBrowser();

        return array_merge($ipInfo, $browserInfo);
    }


}

