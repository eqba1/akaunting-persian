<tr>
    <td>
        <select name="issued_cheques[{{ $i }}][leaf_id]" class="chq-input">
            @foreach ($leaves as $leaf)
                <option value="{{ $leaf->id }}" @selected(($row['leaf_id'] ?? null) == $leaf->id)>{{ $leaf->serial_number }} — {{ $leaf->book->account->name }}</option>
            @endforeach
        </select>
    </td>
    <td><input type="number" step="any" min="0" name="issued_cheques[{{ $i }}][amount]" class="chq-input chq-row-amount" value="{{ $row['amount'] ?? '' }}"></td>
    <td><input type="text" name="issued_cheques[{{ $i }}][due_at]" class="chq-input chq-jdate" autocomplete="off" placeholder="1405/01/01" value="{{ company_date_input($row['due_at'] ?? '') }}"></td>
    <td><input type="text" name="issued_cheques[{{ $i }}][sayad_id]" class="chq-input" maxlength="16" inputmode="numeric" value="{{ $row['sayad_id'] ?? '' }}"></td>
    <td><input type="text" name="issued_cheques[{{ $i }}][description]" class="chq-input" value="{{ $row['description'] ?? '' }}"></td>
    <td style="text-align:center"><input type="checkbox" name="issued_cheques[{{ $i }}][sayad_registered]" value="1" @checked(! empty($row['sayad_registered']))></td>
    <td><button type="button" class="chq-btn chq-btn-danger chq-btn-sm" onclick="chqRemoveRow(this)">{{ trans('cheques::general.buttons.remove') }}</button></td>
</tr>
