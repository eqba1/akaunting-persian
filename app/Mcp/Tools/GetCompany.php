<?php

namespace App\Mcp\Tools;

use App\Mcp\Resources;
use App\Mcp\Tool;
use App\Mcp\ToolResult;

class GetCompany extends Tool
{
    public function name(): string { return 'get_company'; }

    public function title(): string { return 'Company profile'; }

    public function description(): string
    {
        return 'Returns the company this API key works in: name, contact details, default currency, calendar (Jalali or Gregorian) and whether postal labels are enabled. Call it first to learn the defaults.';
    }

    public function group(): string { return 'company'; }

    public function properties(): array { return []; }

    public function rules(): array { return []; }

    public function handle(array $arguments): ToolResult
    {
        return new ToolResult(Resources::company(), 'Read company profile');
    }
}
