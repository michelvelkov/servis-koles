<div class="estimate-row" data-estimate-item>
    <label>Vrsta
        <select data-field="kind" name="items[{{ $index }}][kind]">
            <option value="labor" @selected(($item['kind'] ?? '') === 'labor')>Delo</option>
            <option value="material" @selected(($item['kind'] ?? '') === 'material')>Material</option>
        </select>
        @error("items.$index.kind") <span class="field-error">{{ $message }}</span> @enderror
    </label>
    <label>Opis postavke
        <input data-field="description" name="items[{{ $index }}][description]" value="{{ is_scalar($item['description'] ?? null) ? $item['description'] : '' }}" required maxlength="160">
        @error("items.$index.description") <span class="field-error">{{ $message }}</span> @enderror
    </label>
    <label>Količina
        <input data-field="quantity" type="number" name="items[{{ $index }}][quantity]" value="{{ is_scalar($item['quantity'] ?? null) ? $item['quantity'] : 1 }}" required min="1" max="99">
        @error("items.$index.quantity") <span class="field-error">{{ $message }}</span> @enderror
    </label>
    <label>Cena/kos (€)
        <input data-field="price" name="items[{{ $index }}][price]" value="{{ is_scalar($item['price'] ?? null) ? $item['price'] : '' }}" inputmode="decimal" placeholder="0,00" required maxlength="8">
        @error("items.$index.price") <span class="field-error">{{ $message }}</span> @enderror
    </label>
    <button type="button" class="button button-quiet" data-remove-item hidden>Odstrani</button>
</div>
