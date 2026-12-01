<?php

namespace App\Livewire\Forms;

use App\Enums\CardCondition;
use App\Enums\Edition;
use App\Enums\GradingCompany;
use App\Enums\Language;
use App\Enums\ShippingMethod;
use App\Models\Listing;
use Closure;
use Illuminate\Support\Arr;
use Illuminate\Validation\Rule;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\Form;

/**
 * Champs et règles d'une annonce (RG-04 à RG-09). Réutilisé pour la création et la modification.
 */
class ListingForm extends Form
{
    /** RG-08 : recto et verso au minimum, 8 photos au maximum. */
    public const MIN_PHOTOS = 2;

    public const MAX_PHOTOS = 8;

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
            'photos' => ['required', 'array', 'min:'.self::MIN_PHOTOS, 'max:'.self::MAX_PHOTOS],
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
     * Préremplit le formulaire avec une annonce existante (écran de modification).
     */
    public function fillFromListing(Listing $listing): void
    {
        $this->card_id = $listing->card_id;
        $this->is_graded = $listing->is_graded;
        $this->card_condition = $listing->card_condition?->value;
        $this->grading_company = $listing->grading_company?->value;
        $this->grade = $listing->grade;
        $this->edition = $listing->edition->value;
        $this->language = $listing->language->value;
        // 1999 centimes → « 19.99 » : le format attendu par le champ et par la règle decimal:0,2
        $this->price = number_format($listing->price / 100, 2, '.', '');
        $this->shipping_method = $listing->shipping_method->value;
        $this->description = $listing->description;
    }

    /**
     * Règles de la modification : la carte ne change pas (changer de carte, c'est vendre un autre objet),
     * et les photos gardées comptent avec les nouvelles dans le total de 2 à 8 (RG-08).
     *
     * @return array<string, mixed>
     */
    public function rulesForUpdate(int $keptPhotos): array
    {
        $rules = Arr::except($this->rules(), ['card_id']);

        $rules['photos'] = ['array', function (string $attribute, mixed $value, Closure $fail) use ($keptPhotos) {
            $total = $keptPhotos + count($value);

            if ($total < self::MIN_PHOTOS || $total > self::MAX_PHOTOS) {
                $fail("L'annonce doit garder de 2 à 8 photos (recto et verso au minimum) : elle en aurait {$total}.");
            }
        }];

        return $rules;
    }

    /**
     * RG-07 : en cochant ou décochant « gradée », on vide les champs qui deviennent cachés,
     * sinon une valeur invisible bloquerait l'envoi (un état ET une note).
     */
    public function clearHiddenGradingFields(): void
    {
        if ($this->is_graded) {
            $this->card_condition = null;
        } else {
            $this->grading_company = null;
            $this->grade = null;
        }

        $this->resetErrorBag(['card_condition', 'grading_company', 'grade']);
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
