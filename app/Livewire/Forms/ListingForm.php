<?php

namespace App\Livewire\Forms;

use App\Enums\CardCondition;
use App\Enums\Edition;
use App\Enums\GradingCompany;
use App\Enums\Language;
use App\Enums\ShippingMethod;
use Illuminate\Support\Arr;
use Illuminate\Validation\Rule;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\Form;

/**
 * Champs et règles d'une annonce (RG-04 à RG-09). Réutilisé pour la création et la modification.
 */
class ListingForm extends Form
{
    public ?int $card_id = null;

    public bool $is_graded = false;

    public ?string $card_condition = null;

    public ?string $grading_company = null;

    public ?string $grade = null;

    public ?string $edition = null;

    public ?string $language = null;

    /** Prix saisi en euros (ex. « 12.50 ») : converti en centimes à l'enregistrement (RG-09). */
    public ?string $price = null;

    public ?string $shipping_method = null;

    public ?string $description = null;

    /** @var array<int, TemporaryUploadedFile> */
    public array $photos = [];

    /**
     * @return array<string, mixed>
     */
    protected function rules(): array
    {
        return [
            // RG-04 : une carte existante du catalogue
            'card_id' => ['required', 'integer', Rule::exists('cards', 'id')],

            // RG-07 : si la carte est gradée, l'organisme et la note remplacent l'état
            'is_graded' => ['boolean'],
            'card_condition' => [
                Rule::requiredIf(! $this->is_graded),
                Rule::prohibitedIf($this->is_graded),
                'nullable',
                Rule::enum(CardCondition::class),
            ],
            'grading_company' => [Rule::requiredIf($this->is_graded), 'nullable', Rule::enum(GradingCompany::class)],
            'grade' => [Rule::requiredIf($this->is_graded), 'nullable', 'numeric', 'between:1,10', 'multiple_of:0.5'],

            // RG-05 et RG-06
            'edition' => ['required', Rule::enum(Edition::class)],
            'language' => ['required', Rule::enum(Language::class)],

            // RG-09 : de 1 € à 10 000 €, au centime près
            'price' => ['required', 'numeric', 'decimal:0,2', 'between:1,10000'],

            'shipping_method' => ['required', Rule::enum(ShippingMethod::class)],
            'description' => ['nullable', 'string', 'max:2000'],

            // RG-08 : 2 à 8 photos, JPEG / PNG / WebP, 5 Mo maximum chacune
            'photos' => ['required', 'array', 'min:2', 'max:8'],
            'photos.*' => ['image', 'mimes:jpeg,png,webp', 'max:5120'],
        ];
    }

    /**
     * Valide seulement certains champs (une étape du formulaire), avec les mêmes règles que rules().
     *
     * @param  list<string>  $fields
     */
    public function validateFields(array $fields): void
    {
        $this->validate(Arr::only($this->rules(), $fields));
    }

    /**
     * Noms des champs dans les messages d'erreur (« Le champ prix est obligatoire »).
     *
     * @return array<string, string>
     */
    protected function validationAttributes(): array
    {
        return [
            'card_id' => 'carte',
            'card_condition' => 'état',
            'grading_company' => 'organisme de gradation',
            'grade' => 'note',
            'edition' => 'édition',
            'language' => 'langue',
            'price' => 'prix',
            'shipping_method' => 'mode d\'envoi',
            'photos' => 'photos',
            'photos.*' => 'photo',
        ];
    }
}
