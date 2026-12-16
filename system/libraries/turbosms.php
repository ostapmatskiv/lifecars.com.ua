<?php if (!defined('SYS_PATH')) exit('Access denied');

/**
 * Відправка SMS через TurboSMS HTTP API (авторизація за токеном).
 * config.php: $config['turbosms'] = array('token' => '...', 'sender' => '...');
 */
class turbosms {

	private $sender;
	private $token;
	private $apiUrl = 'https://api.turbosms.ua/message/send.json';
	public $error = '';

	public function __construct($cfg)
	{
		$this->sender = $cfg['sender'] ?? '';
		$this->token = $cfg['token'] ?? '';
	}

	/**
	 * Повертає true тільки якщо сервіс прийняв повідомлення; причина помилки - у $this->error і в cache/turbosms.log
	 */
	function send($phone, $text)
	{
		$this->error = '';
		if(empty($this->token) || empty($this->sender))
			return $this->fail('empty token/sender in config');
		if(!function_exists('curl_init'))
			return $this->fail('php-curl extension is not installed');

		$message = array(
			'recipients' => array($this->phoneFormat($phone)),
			'sms' => array('sender' => $this->sender, 'text' => $text)
		);

		$ch = curl_init($this->apiUrl);
		curl_setopt_array($ch, array(
			CURLOPT_POST => true,
			CURLOPT_POSTFIELDS => json_encode($message),
			CURLOPT_HTTPHEADER => array('Content-Type: application/json', 'Authorization: Bearer '.$this->token),
			CURLOPT_RETURNTRANSFER => true,
			CURLOPT_CONNECTTIMEOUT => 10,
			CURLOPT_TIMEOUT => 20
		));
		$body = curl_exec($ch);
		if($body === false)
			return $this->fail('curl: '.curl_error($ch));
		$httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);

		$response = json_decode($body, true);
		if(!is_array($response))
			return $this->fail('http '.$httpCode.': invalid response');

		// успіх - лише якщо отримувачу присвоєно message_id (помилка по номеру теж приходить у response_result)
		$recipient = $response['response_result'][0] ?? array();
		if(!empty($recipient['message_id']))
			return true;

		$code = $recipient['response_code'] ?? ($response['response_code'] ?? '?');
		$status = $recipient['response_status'] ?? ($response['response_status'] ?? 'unknown error');
		return $this->fail('http '.$httpCode.', code '.$code.': '.$status);
	}

	private function phoneFormat($phone)
	{
		$phone = preg_replace('/\D/', '', (string) $phone);
		if(strlen($phone) == 10 && $phone[0] == '0')
			$phone = '38'.$phone;
		elseif(strlen($phone) == 11 && $phone[0] == '8')
			$phone = '3'.$phone;
		return $phone;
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
