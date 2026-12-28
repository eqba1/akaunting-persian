<?php

namespace Modules\BankTransfer\Models;

use App\Traits\Tenants;
use Illuminate\Database\Eloquent\Model as Eloquent;
use Illuminate\Database\Eloquent\SoftDeletes;
use Modules\BankTransfer\Support\IranianBanking;

class BankAccount extends Eloquent
{
    use SoftDeletes, Tenants;

    protected $table = 'bank_transfer_accounts';

    protected $fillable = [
        'company_id', 'holder_name', 'bank_name', 'card_number', 'account_number', 'sheba',
        'ledger_account_id', 'enabled', 'sort', 'created_from', 'created_by',
    ];

    protected $casts = [
        'enabled' => 'boolean',
        'sort' => 'integer',
        'ledger_account_id' => 'integer',
    ];

    public function scopeEnabled($query)
    {
        return $query->where('enabled', 1);
    }

    public function snapshot(): array
    {
        return [
            'holder_name' => $this->holder_name,
            'bank_name' => $this->bank_name,
            'card_number' => $this->card_number,
            'account_number' => $this->account_number,
            'sheba' => $this->sheba,
        ];
    }

    public function formattedCard(): ?string
    {
        return $this->card_number ? IranianBanking::formatCard($this->card_number) : null;
    }

    public function formattedSheba(): ?string
    {
        return $this->sheba ? IranianBanking::formatSheba($this->sheba) : null;
    }
}
