<tr>
    <td><input type="text" name="cheques[{{ $i }}][number]" class="chq-input" value="{{ $row['number'] ?? '' }}"></td>
    <td><input type="text" name="cheques[{{ $i }}][sayad_id]" class="chq-input" maxlength="16" inputmode="numeric" value="{{ $row['sayad_id'] ?? '' }}"></td>
    <td><input type="number" step="any" min="0" name="cheques[{{ $i }}][amount]" class="chq-input chq-row-amount" value="{{ $row['amount'] ?? '' }}"></td>
    <td><input type="text" name="cheques[{{ $i }}][due_at]" class="chq-input chq-jdate" autocomplete="off" placeholder="1405/01/01" value="{{ company_date_input($row['due_at'] ?? '') }}"></td>
    <td><input type="text" name="cheques[{{ $i }}][bank_name]" class="chq-input" value="{{ $row['bank_name'] ?? '' }}"></td>
    <td><input type="text" name="cheques[{{ $i }}][branch_code]" class="chq-input" value="{{ $row['branch_code'] ?? '' }}"></td>
    <td><input type="text" name="cheques[{{ $i }}][branch_name]" class="chq-input" value="{{ $row['branch_name'] ?? '' }}"></td>
    <td><input type="text" name="cheques[{{ $i }}][bank_account_number]" class="chq-input" value="{{ $row['bank_account_number'] ?? '' }}"></td>
    <td><input type="text" name="cheques[{{ $i }}][description]" class="chq-input" value="{{ $row['description'] ?? '' }}"></td>
    <td><input type="text" name="cheques[{{ $i }}][owner_name]" class="chq-input" value="{{ $row['owner_name'] ?? '' }}"></td>
    <td style="text-align:center"><input type="checkbox" name="cheques[{{ $i }}][sayad_registered]" value="1" @checked(! empty($row['sayad_registered']))></td>
    <td><button type="button" class="chq-btn chq-btn-danger chq-btn-sm" onclick="chqRemoveRow(this)">{{ trans('cheques::general.buttons.remove') }}</button></td>
</tr>
