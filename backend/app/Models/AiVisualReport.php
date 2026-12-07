<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class AiVisualReport extends Model {
    public $incrementing = false;
    protected $keyType = 'string';
    protected $guarded = [];
    protected function casts(): array { return ['content'=>'encrypted:array', 'reviewed_at'=>'datetime']; }
}
