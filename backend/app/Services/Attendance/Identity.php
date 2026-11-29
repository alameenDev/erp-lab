<?php
namespace App\Services\Attendance;
use Illuminate\Validation\ValidationException;
class Identity {
 public function engine(): \lbuchs\WebAuthn\WebAuthn {
  require_once app_path('ThirdParty/WebAuthn/src/WebAuthn.php');
  $origin=$this->origin();
  return new \lbuchs\WebAuthn\WebAuthn('Digital Lab Attendance',parse_url($origin,PHP_URL_HOST),['none'],true);
 }
 public function origin(): string {
  $url=rtrim(config('attendance.origin',config('app.url')),'/');
  abort_unless(parse_url($url,PHP_URL_SCHEME)==='https' && !parse_url($url,PHP_URL_PATH) && !parse_url($url,PHP_URL_QUERY),503,'يجب ضبط عنوان HTTPS للبوابة قبل تفعيل التحقق.');
  return $url;
 }
 public static function encode(string $bytes): string {return rtrim(strtr(base64_encode($bytes),'+/','-_'),'=');}
 public static function decode(string $value): string {$decoded=base64_decode(strtr($value,'-_','+/'),true);abort_if($decoded===false,422,'بيانات تحقق غير صالحة.');return $decoded;}
 public function client(string $value): string {
  $raw=self::decode($value);$data=json_decode($raw,true);
  abort_unless(is_array($data)&&($data['origin']??null)===$this->origin()&&empty($data['crossOrigin'])&&!isset($data['topOrigin']),422,'مصدر التحقق غير صالح.');return $raw;
 }
 public function register(array $data,string $challenge): object {
  try{return $this->engine()->processCreate($this->client($data['clientDataJSON']),self::decode($data['attestationObject']),self::decode($challenge),true,true);}
  catch(\Throwable $e){throw ValidationException::withMessages(['identity'=>'تعذر التحقق من الجهاز. أعد المحاولة.']);}
 }
 public function verify(array $data,object $credential,string $challenge): int {
  try{$engine=$this->engine();abort_unless(hash_equals($credential->credential_id,$data['id']),422);$engine->processGet($this->client($data['clientDataJSON']),self::decode($data['authenticatorData']),self::decode($data['signature']),$credential->public_key,self::decode($challenge),(int)$credential->counter,true,true);return $engine->getSignatureCounter()??0;}
  catch(\Throwable $e){throw ValidationException::withMessages(['identity'=>'فشل التحقق أو تم استخدام وسيلة تحقق غير مسجلة.']);}
 }
}
