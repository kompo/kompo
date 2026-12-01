<?php

namespace Kompo;

use Closure;
use Illuminate\Database\Eloquent\Model;
use Kompo\Core\DependencyResolver;
use Kompo\Core\IconGenerator;
use Kompo\Core\KompoTarget;
use Kompo\Core\Util;
use Kompo\Database\EloquentField;
use Kompo\Elements\Field;
use Kompo\Elements\Managers\FormField;
use Kompo\Routing\RouteFinder;

class Select extends Field
{
    use \Kompo\Elements\Traits\FocusBlur;

    public $vueComponent = 'Select';

    const NO_OPTIONS_FOUND = 'No results found';

    const ENTER_MORE_CHARACTERS = 'Please enter more than :MIN characters...';

    public $options = [];

    protected $optionsKey;
    protected $optionsLabel;
    protected $morphToModel;

    protected $retrieveMethod;

    protected $orderBy = [];

    protected function initialize($label)
    {
        parent::initialize($label);

        $this->noResultsMessage(self::NO_OPTIONS_FOUND);

        $this->icons(_Svg('chevron-up')->class('text-xl'), _Svg('chevron-down')->class('text-xl')); // Defaults icons
    }

    //TODO DOCUMENT
    public function noResultsMessage($message)
    {
        return $this->config([
            'noOptionsFound' => __($message),
        ]);
    }

    public function prepareForFront($komponent)
    {
        //Load options...
        if ($this->optionsKey && $this->optionsLabel && !$this->config('ajaxOptions')) {
            $this->options(
                EloquentField::getRelatedCandidates($komponent->model, $this->name, FormField::getConfig($this, 'morphToModel')),
                $this->optionsKey,
                $this->optionsLabel
            );
        }

        if ($this->config('ajaxOptions') && $this->value) {
            $this->retrieveOptionsFromValue($komponent);
        }

        $this->setValueForFront();
    }

    protected function retrieveOptionsFromValue($komponent)
    {
        if ($this->retrieveMethod && method_exists($komponent, $this->retrieveMethod)) {
            $this->options(Util::collect($this->value)->mapWithKeys(function ($optionKey) use ($komponent) {
                return $komponent->{$this->retrieveMethod}($optionKey);
            }));
        } elseif ($this->optionsKey && $this->optionsLabel) {
            $this->options(Util::collect($this->value), $this->optionsKey, $this->optionsLabel);
        } else {
            //Not recommended last case scenario. This will load all options which may not be desired.
            //User should fix by using the above scenarios. Should I throw error or not?? No for now: worst case, the query will be slow.
            $allOptions = DependencyResolver::callKomponentMethod(
                $komponent,
                KompoTarget::getDecrypted($this->config('ajaxOptionsMethod')),
                ['search' => '']
            )->all();

            $this->options(Util::collect($this->value)->mapWithKeys(function ($optionKey) use ($allOptions) {
                if ($optionKey instanceof Model) {
                    $optionKey = $optionKey->getKey();
                }

                return [$optionKey => $allOptions[$optionKey]];
            }));
        }
    }

    protected function setValueForFront()
    {
        // 0 is a value: an option keyed 0 must show as chosen.
        $this->value = !$this->value && $this->value !== 0 && $this->value !== '0' ? null : (
            ($key = $this->valueKeyName($this->value)) ? $this->value->{$key} : $this->value
        );
    }

    protected function valueKeyName($value)
    {
        return $this->optionsKey ?: ($value instanceof Model ? $value->getKeyName() : null);
    }

    /**
     * Sets the Element's options.
     * You may use an `associative array` directly:
     * <php>->options([
     *    'value1' => 'label1',
     *    'value2' => 'label2',
     *    ...
     * ])</php>
     * Or Laravel's `pluck` method :
     * <php>->options(Tags::pluck('tag_name', 'tag_id'))</php>
     * Or with `mapWithKeys` to have an id/label pair:
     * <php>->options(
     *      User::get()->mapWithKeys(fn($user) => [
     *          $user->id => _Html($user->name)
     *      ])
     * )</php>
     * Note: For `Selects`, the label can also be an Element, a Layout with nested elements...
     *
     * @param array|Collection $options An associative array the values and labels of the options.
     *
     * @return self
     */
    public function options($options = [], $optionsKey = null, $optionsLabel = null)
    {
        $this->options = self::transformOptions($options, $optionsKey, $optionsLabel);

        return $this;
    }

    /**
     * Transforms an associative array of options to the required format for the Front End select plugin.
     *
     * @param array|Illuminate\Support\Collection $options
     * @param null|string                         $optionsKey
     * @param null|array                          $optionsLabel
     *
     * @return self
     */
    public static function transformOptions($options = [], $optionsKey = null, $optionsLabel = null)
    {
        foreach ($options as $key => $value) {
            $results[] = [
                'label' => $optionsLabel ? static::transformLabel($optionsLabel, $value) : $value,
                'value' => $optionsKey ? $value->{$optionsKey} : $key,
            ];
        }

        return $results ?? [];
    }

    protected static function transformLabel($optionsLabel, $value)
    {
        if ($optionsLabel instanceof Card) {
            $computedLabel = clone $optionsLabel;
            $computedLabel->elements = static::transformLabelKey($computedLabel->elements, $value);

            return $computedLabel;
        } elseif (is_array($optionsLabel)) {
            return static::transformLabelKey($optionsLabel, $value);
        } elseif ($optionsLabel instanceof Closure && is_callable($optionsLabel)) {
            return $optionsLabel($value);
        } else { //if string
            return $value->{$optionsLabel};
        }
    }

    protected static function transformLabelKey($specsArray, $value)
    {
        return collect($specsArray)->map(function ($mapping) use ($value) {
            return $mapping instanceof Closure && is_callable($mapping) ?

                    $mapping($value) :

                    $mapping;
        })->all();
    }

    /**
     * A cleaner way, <u>when you are using Eloquent relationships</u>, is to use this method that does the query for you. You need to specify the value/label columns in the parameters. For example:
     * <php>Select::form('Pick the tags')
     *    ->name('tags')  //<-- Kompo will know this is the Tag Model
     *    ->optionsFrom('tag_id', 'tag_name') //<-- value / label convention</php>
     * When displaying a <b>CustomLabel</b>, `$labelColumns` accepts an array of <b>strings</b> or <b>Closures</b>:
     * <php>Select::form('Pick the tags')->name('tags')
     *    ->optionsFrom('id', IconText::form([ //<-- using a custom Label component
     *       'text' => 'name',  //$tag->name
     *       'icon' => `function`($tag){ return $tag->published ? 'icon-check' : 'icon-edit'; }
     *    ]))</php>.
     *
     * @param string                  $keyColumn    The key representing the value of the element saved in the DB.
     * @param string|array|Kompo\Card $labelColumns Can be a simple string, an associative array of <b>strings</b> or <b>Closures</b> or a Card component.
     * @param string|null             $morphToModel If MorphTo relation, we need to specify the model because it is unknown in the model's relationship.
     *
     * @return self
     */
    public function optionsFrom($keyColumn, $labelColumns, $morphToModel = null)
    {
        $this->optionsKey = $keyColumn;
        $this->optionsLabel = $labelColumns;

        $this->morphToModel($morphToModel);

        return $this;
    }

    /**
     * If dealing with a MorphTo relation, we need to specify the model because it is unknown in the model's relationship.
     * No need to use this method if already specified with optionsFrom().
     *
     * @param string $morphToModel The morph to model class as stored in the DB.
     *
     * @return self
     */
    public function morphToModel($morphToModel)
    {
        FormField::setConfig($this, 'morphToModel', $morphToModel);

        return $this;
    }

    /**
     * You may load the select options from the backend using the user's input.
     * For that, a new public method in your class is needed to return the matched options.
     * Note that the requests are debounced.
     * For example:
     * <php>public function render()
     * {
     *    return [
     *       //User can search and matched options will be loaded from the backend
     *       Select::form('Users')
     *          ->optionsFrom('id','name')
     *          ->searchOptions(2, 'searchUsers')
     *    ]
     * }.
     *
     * //A new method is added to the Form class to send the matched options back.
     * public function searchUsers($search = '') //<-- The search value (can be empty)
     * {
     *     return Users::where('name', 'LIKE', '%'.$search.'%')
     *        ->pluck('name', 'id'); //return an associative array.
     * }
     * </php>
     * If the `$searchMethod` parameter is left blank, the default method will be 'search{ucfirst(field_name)}'.
     * For example, for a field name of users, you may directly declare a searchUsers method in your Form Class to return the options.
     *
     * @param int         $minSearchLength The minimum search length
     * @param string      $searchMethod    The method to search the options from the AJAX request.
     * @param string|null $retrieveMethod  (optional) The method to convert a DB value into an option on display.
     *
     * @return self
     */
    public function searchOptions($minSearchLength = 0, $searchMethod = null, $retrieveMethod = null)
    {
        $this->retrieveMethod = $retrieveMethod ?: $this->inferOptionsMethod('retrieve');

        return RouteFinder::activateRoute($this)->config([
            'ajaxOptions'         => true,
            'ajaxMinSearchLength' => $minSearchLength,
            'enterMoreCharacters' => __(self::ENTER_MORE_CHARACTERS, ['min' => $minSearchLength]),
            'ajaxOptionsMethod'   => KompoTarget::getEncrypted($searchMethod ?: $this->inferOptionsMethod('search')),
        ]);
    }

    /**
     * You may load the select options from the backend using another field's value.
     * For that, a new public method in your class is needed to return the new options.
     * For example:
     * <php>public function render()
     * {
     *    return [
     *       Select::form('Category')
     *          ->optionsFrom('category_id', 'category_name'),
     *       //Tags options will load by Ajax when a category changes
     *       Select::form('Tags')
     *          ->optionsFromField('category', 'getTags')
     *    ]
     * }.
     *
     * //A new method is added to the Form class to send the new options back.
     * public function getTags($value) //<-- the selected category's value.
     * {
     *     return Tags::where('category_id', $value)
     *       ->pluck('tag_name', 'tag_id'); //return an associative array.
     * }
     * </php>
     * If the `$searchMethod` parameter is left blank, the default method will be 'search{ucfirst(field_name)}'.
     * For example, for a field name of first_name, you may directly declare a searchFirstName method in your Form Class to return the options.
     *
     * @param string      $otherFieldName The other field's name.
     * @param string|null $searchMethod   The public method name
     * @param string      $retrieveMethod The method to convert a DB value into an option on display.
     *
     * @return self
     */
    public function optionsFromField($otherFieldName, $searchMethod = null, $retrieveMethod = null)
    {
        $this->retrieveMethod = $retrieveMethod ?: $this->inferOptionsMethod('retrieve');

        return RouteFinder::activateRoute($this)->config([
            'ajaxOptions'          => true,
            'ajaxOptionsFromField' => $otherFieldName,
            'ajaxOptionsMethod'    => KompoTarget::getEncrypted($searchMethod ?: $this->inferOptionsMethod('search')),
        ]);
    }

    protected function inferOptionsMethod($step = 'search')
    {
        $cleanName = array_map('ucfirst', explode('.', $this->name));

        return $step.implode('', $cleanName);
    }

    public function icons($iconUp, $iconDown)
    {
        return $this->iconUp($iconUp)->iconDown($iconDown);
    }

    public function iconUp($icon)
    {
        return $this->config([
            'iconUp' => IconGenerator::toHtml($icon),
        ]);
    }

    public function iconDown($icon)
    {
        return $this->config([
            'iconDown' => IconGenerator::toHtml($icon),
        ]);
    }
}
