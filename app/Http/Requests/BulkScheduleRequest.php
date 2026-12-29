<?php

namespace App\Http\Requests;

use App\Models\Client;
use App\Services\BulkScheduleDrafts;
use App\Services\ClientContentFiles;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Validator as Validation;
use Illuminate\Validation\ValidationException;
use Illuminate\Validation\Validator;

class BulkScheduleRequest extends FormRequest
{
    /** @var list<array<string, mixed>> */
    private array $contents = [];

    protected function prepareForValidation(): void
    {
        // A single JSON field keeps partial rows and empty arrays intact in multipart requests.
        if ($this->has('batch')) {
            $raw = $this->input('batch');
            $batch = is_string($raw) ? json_decode($raw, true, 16) : null;
            if (! is_array($batch)) {
                throw ValidationException::withMessages(['batch' => 'Data jadwal tidak lengkap. Coba lagi.']);
            }
            $this->merge(Arr::only($batch, ['defaults', 'items', 'references', 'upload_format', 'draft_version']));
        }
    }

    public static function fileLimit(): int
    {
        return (int) ini_get('max_file_uploads');
    }

    public static function itemLimit(): int
    {
        // Reserve one destination field, then 19 scalar inputs per full carousel:
        // title, format, caption, link, slot, 2 platforms, 10 files, cover and music.
        return max(0, intdiv((int) ini_get('max_input_vars') - 1, 19));
    }

    /** @return array<string, list<string>> */
    public function rules(): array
    {
        $remote = ! $this->has('references') && app(ClientContentFiles::class)->usesDirectUploads();
        $limit = $remote ? self::itemLimit() * 12 : self::fileLimit();

        return [
            'destination' => ['nullable', 'string', 'size:64'],
            'draft_version' => ['nullable', 'uuid'],
            'references' => [$this->filled('draft_version') ? 'required' : 'prohibited', 'array', 'list', 'max:'.$limit],
            'references.*' => ['required', 'string', 'max:36'],
            'uploads' => ['required_without:references', 'array', 'list', 'max:'.$limit],
            'uploads.*' => ['required', $remote ? 'array:path,name,mime,size' : 'file'],
            'items' => ['required', 'array', 'list', 'max:'.self::itemLimit()],
            'items.*' => ['required', 'array:title,format,platforms,caption,link_label,media,cover,music,slot'],
            'items.*.slot' => ['required', 'date_format:Y-m-d H:i', 'distinct'],
            'items.*.media' => ['required', 'array', 'list', 'max:10'],
            'items.*.media.*' => ['required', 'integer', 'min:0'],
            'items.*.cover' => ['nullable', 'integer', 'min:0'],
            'items.*.music' => ['nullable', 'integer', 'min:0'],
        ];
    }

    /** @return array<string,string> */
    public function messages(): array
    {
        return ['items.*.slot.distinct' => 'This time slot is already booked. Choose another one.'];
    }

    /** @return list<Closure(Validator): void> */
    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $data = $validator->getData();
            $uploads = $data['uploads'] ?? [];
            if (isset($data['references'])) {
                $client = $this->route('client');
                abort_unless($client instanceof Client, 404);
                $uploads = app(BulkScheduleDrafts::class)->resolve(
                    $client, $this->user(), $data['draft_version'] ?? null, $data['references'], $uploads,
                );
            }
            $used = [];
            foreach ($data['items'] as $index => $row) {
                $remote = is_array($uploads[0] ?? null);
                $prefix = $remote ? 'remote_' : '';
                $media = [];
                foreach ($row['media'] as $position => $key) {
                    if (! isset($uploads[$key])) {
                        $validator->errors()->add("items.$index.media.$position", 'File media tidak ditemukan.');
                    } else {
                        $used[$key] = true;
                        $media[] = $uploads[$key];
                    }
                }
                $assets = [$prefix.'media' => $media];
                foreach (['cover', 'music'] as $field) {
                    if (isset($row[$field])) {
                        $key = $row[$field];
                        if (! isset($uploads[$key])) {
                            $validator->errors()->add("items.$index.$field", 'File tidak ditemukan.');
                        } else {
                            $used[$key] = true;
                            $assets[$prefix.$field] = $uploads[$key];
                        }
                    }
                }
                unset($row['media'], $row['cover'], $row['music']);
                $request = StoreClientContentRequest::create('/', 'POST', $remote ? [...$row, ...$assets] : $row, [], $remote ? [] : $assets);
                $item = Validation::make($request->all(), $this->itemRules($request), [], $request->attributes());
                foreach ($request->after() as $check) {
                    $item->after($check);
                }
                if ($item->fails()) {
                    foreach ($item->errors()->messages() as $field => $messages) {
                        $validator->errors()->add("items.$index.".preg_replace('/^remote_/', '', $field), $messages[0]);
                    }

                    continue;
                }
                $this->contents[] = $item->validated();
            }
            if (isset($data['references']) && count($used) !== count($uploads)) {
                $validator->errors()->add('uploads', 'Hapus file yang tidak digunakan dan coba lagi.');
            }
        }];
    }

    /** @return array<string, mixed> */
    protected function itemRules(StoreClientContentRequest $request): array
    {
        return $request->rules();
    }

    /** @return non-empty-list<array<string, mixed>> */
    public function contents(): array
    {
        if ($this->contents === []) {
            throw ValidationException::withMessages(['items' => 'Tambahkan minimal satu konten.']);
        }

        return $this->contents;
    }
}
