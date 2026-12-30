<?php
namespace App\Console\Commands;
use Illuminate\Console\Command;
use App\Models\User;
class DesktopStation extends Command
{
    protected $signature='desktop:station {lab} {license} {device}';
    protected $description='Generate station configuration for the server environment';
    public function handle():int
    {
        $lab=User::where('role_id',2)->findOrFail($this->argument('lab'));
        $device=$this->argument('device');
        $license=$this->argument('license');
        if (!preg_match('/^[a-f0-9]{64}$/D',$device)||!preg_match('/^[a-zA-Z0-9-]{8,100}$/D',$license)) return 1;
        $code=$this->secret('Activation code (16–128 characters)');
        if (strlen((string)$code)<16 || strlen($code)>128 || $this->secret('Repeat code')!==$code) return 1;
        $list=config('desktop_cloud.stations',[]);
        $list[$lab->id]=compact('device','license')+['hash'=>password_hash($code,PASSWORD_ARGON2ID)];
        $this->line("DL_STATIONS='".json_encode($list,JSON_THROW_ON_ERROR)."'");
        return 0;
    }
}