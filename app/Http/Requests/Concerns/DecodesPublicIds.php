<?php

namespace App\Http\Requests\Concerns;

use App\Support\PublicId;

/**
 * Decrypts public ids before validation, so rules, DTOs and repositories work with real ids.
 *
 * The request input itself is left untouched, which keeps pagination links encrypted.
 * A value that can't be decrypted (including a plain number) becomes 0, so the field's
 * `exists` rule rejects it with "The selected … is invalid."
 */
trait DecodesPublicIds
{
    /** @return array<string, class-string> field => model */
    abstract protected function publicIds(): array;

    public function validationData(): array
    {
        $data = $this->all();

        foreach ($this->publicIds() as $field => $model) {
            if (isset($data[$field]) && $data[$field] !== '') {
                $data[$field] = PublicId::decode($model, $data[$field]) ?? 0;
            }
        }

        return $data;
    }
}
