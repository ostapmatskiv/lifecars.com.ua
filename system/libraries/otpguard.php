<?php

/**
 * Захист SMS-кодів від перебору та спаму.
 * Лічильники зберігаються на сервері по номеру телефону (а не в сесії),
 * тому новий PHPSESSID/cookie не скидає ліміти.
 */
class OtpGuard
{
    const MAX_SENDS   = 5;     // SMS на номер за вікно
    const SEND_WINDOW = 3600;
    const MAX_FAILS   = 5;     // невдалих спроб за вікно
    const FAIL_WINDOW = 900;
    const CODE_TTL    = 300;   // код діє 5 хвилин
    const MIN_RESEND  = 60;    // пауза між SMS

    private static function file($phone)
    {
        $dir = CACHE_PATH . 'otp' . DIRSEP;
        if(!is_dir($dir))
        {
            @mkdir($dir, 0700, true);
            @file_put_contents($dir . '.htaccess', "Require all denied\nDeny from all\n");
        }
        return $dir . hash('sha256', 'otp|' . $phone . '|' . SYS_PASSWORD) . '.json';
    }

    private static function load($phone)
    {
        $d = @json_decode((string) @file_get_contents(self::file($phone)), true);
        if(!is_array($d))
            $d = array();
        $now = time();
        $d['sends'] = array_values(array_filter($d['sends'] ?? array(), function($t) use ($now) { return $t > $now - OtpGuard::SEND_WINDOW; }));
        $d['fails'] = array_values(array_filter($d['fails'] ?? array(), function($t) use ($now) { return $t > $now - OtpGuard::FAIL_WINDOW; }));
        return $d;
    }

    private static function save($phone, $d)
    {
        @file_put_contents(self::file($phone), json_encode($d), LOCK_EX);
    }

    /** Чи можна відправити ще одну SMS */
    public static function canSend($phone)
    {
        $d = self::load($phone);
        if(count($d['sends']) >= self::MAX_SENDS)
            return false;
        if($d['sends'] && end($d['sends']) > time() - self::MIN_RESEND)
            return false;
        return true;
    }

    /** Створює новий код (скидає старий), реєструє відправку */
    public static function issue($phone)
    {
        $code = (string) random_int(100000, 999999);
        $d = self::load($phone);
        $d['sends'][] = time();
        $d['fails'] = array();
        $d['code'] = hash_hmac('sha256', $code, 'otp-code|' . SYS_PASSWORD);
        $d['exp'] = time() + self::CODE_TTL;
        self::save($phone, $d);
        return $code;
    }

    /** Робить код недійсним після успішного входу/реєстрації */
    public static function consume($phone)
    {
        $d = self::load($phone);
        unset($d['code'], $d['exp']);
        self::save($phone, $d);
    }

    /** Перевірка коду: обмеження спроб, TTL, одноразовість */
    public static function verify($phone, $code, $consume = false)
    {
        $d = self::load($phone);
        if(count($d['fails']) >= self::MAX_FAILS)
            return false;
        $ok = !empty($d['code']) && ($d['exp'] ?? 0) >= time() && is_string($code) && preg_match('/^\d{6}$/', $code)
            && hash_equals($d['code'], hash_hmac('sha256', $code, 'otp-code|' . SYS_PASSWORD));
        if($ok)
        {
            if($consume)
                unset($d['code'], $d['exp']);
            $d['fails'] = array();
        }
        else
            $d['fails'][] = time();
        self::save($phone, $d);
        return $ok;
    }
}

?>
