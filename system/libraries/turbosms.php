<?php if (!defined('SYS_PATH')) exit('Access denied');


class turbosms {

	private $sender;
	private $login;
	private $password;
	public $error = '';

	public function __construct($cfg)
	{
		$this->sender = $cfg['sender'];
		$this->login = $cfg['login'];
		$this->password = $cfg['password'];
	}

	/**
	 * Відправка SMS через TurboSMS (SOAP).
	 * Повертає true тільки якщо сервіс підтвердив відправку; причина помилки - у $this->error і в cache/turbosms.log
	 */
	function send($phone, $text)
	{
		$this->error = '';
		if(empty($this->login) || empty($this->password))
			return $this->fail('empty login/password in config');

		if(!class_exists('SoapClient'))
			return $this->fail('php-soap extension is not installed');

		try {
			$client = new SoapClient('http://turbosms.in.ua/api/wsdl.html', array('connection_timeout' => 10, 'exceptions' => true));

			$res = $client->Auth(array('login' => $this->login, 'password' => $this->password));
			$auth = isset($res->AuthResult) ? (string) $res->AuthResult : '';
			if(stripos($auth, 'успешно') === false && stripos($auth, 'успішно') === false)
				return $this->fail('auth: '.$auth);

			$res = $client->SendSMS(array('sender' => $this->sender, 'destination' => $phone, 'text' => $text));
			$result = $res->SendSMSResult->ResultArray ?? array();
			$first = is_array($result) ? (string) ($result[0] ?? '') : (string) $result;
			if(stripos($first, 'успешно') === false && stripos($first, 'успішно') === false)
				return $this->fail('send: '.(is_array($result) ? implode(' | ', $result) : $first));
		}
		catch (Throwable $e) {
			return $this->fail('exception: '.$e->getMessage());
		}
		return true;
	}

	private function fail($message)
	{
		$this->error = $message;
		$dir = defined('CACHE_PATH') ? CACHE_PATH : '';
		if($dir)
			@file_put_contents($dir.'turbosms.log', date('Y-m-d H:i:s').' '.$message."\n", FILE_APPEND | LOCK_EX);
		return false;
	}

}

?>
