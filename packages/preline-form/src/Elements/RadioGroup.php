<?php

declare(strict_types=1);

namespace Laravolt\PrelineForm\Elements;

class RadioGroup extends Element
{
    protected $name;

    protected $options = [];

    protected $checkedValue;

    protected $hasError = false;

    protected $errorMessage = '';

    protected $inline = false;

    public function __construct($name, $options = [])
    {
        $this->name = $name;
        $this->options = $options;
    }

    public function options($options)
    {
        $this->options = $options;

        return $this;
    }

    public function checked($value)
    {
        $this->checkedValue = $value;

        return $this;
    }

    public function defaultChecked($value)
    {
        if (is_null($this->checkedValue)) {
            $this->checked($value);
        }

        return $this;
    }

    public function setChecked($value)
    {
        return $this->checked($value);
    }

    public function inline($inline = true)
    {
        $this->inline = $inline;

        return $this;
    }

    public function setError($message = '')
    {
        $this->hasError = true;
        $this->errorMessage = $message;

        return $this;
    }

    public function displayValue()
    {
        if ($this->checkedValue === null) {
            return '';
        }

        return static::escapeDisplayValue($this->options[$this->checkedValue] ?? $this->checkedValue);
    }

    public function render()
    {
        if ($this->label) {
            return $this->renderField();
        }

        return $this->renderControl();
    }

    protected function hasError()
    {
        return $this->hasError;
    }

    protected function getError()
    {
        return $this->errorMessage;
    }

    protected function renderControl()
    {
        $output = '<div class="space-y-2">';

        foreach ($this->options as $value => $label) {
            $id = $this->name.'_'.$value.'_'.bin2hex(random_bytes(8));
            $radio = new RadioButton($this->name, $value);
            $radio->attributes(compact('id'));

            if ($this->checkedValue === $value) {
                $radio->checked(true);
            }

            if ($this->hasError) {
                $radio->setError();
            }

            $output .= '<div class="flex">';
            $output .= sprintf('<input%s>', $radio->renderAttributes());
            $output .= sprintf('<label class="text-sm text-gray-500 ms-3 dark:text-gray-400" for="%s">%s</label>', form_escape($id), form_escape($label));
            $output .= '</div>';
        }

        $output .= '</div>';

        return $output;
    }
}
