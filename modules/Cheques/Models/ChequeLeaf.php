<?php

namespace Modules\Cheques\Models;

use App\Abstracts\Model;

class ChequeLeaf extends Model
{
    public const UNUSED = 'unused';
    public const USED = 'used';
    public const VOID = 'void';

    protected $table = 'cheque_leaves';

    protected $fillable = ['company_id', 'book_id', 'serial_number', 'sayad_id', 'status', 'cheque_id', 'created_from', 'created_by'];

    public function book()
    {
        return $this->belongsTo(ChequeBook::class, 'book_id');
    }

    public function cheque()
    {
        return $this->belongsTo(Cheque::class, 'cheque_id');
    }

    public function scopeUnused($query)
    {
        return $query->where('status', self::UNUSED);
    }

    /**
     * Serial numbers keep their leading zeros: 000120 + 5 => 000125
     */
    public static function serialAt(string $start, int $offset): string
    {
        $next = (string) ((int) $start + $offset);

        return str_pad($next, strlen($start), '0', STR_PAD_LEFT);
    }
}
