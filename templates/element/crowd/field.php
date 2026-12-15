<?php
/**
 * One form field in Bootstrap markup, with BootstrapUI's FormHelper (as in
 * Cronyx apps) and with CakePHP's plain one.
 *
 *     echo $this->element('Crowd.crowd/field', ['field' => 'email', 'options' => ['label' => 'E-mail']]);
 *
 * @var \Cake\View\View $this
 * @var string $field Field name
 * @var array<string, mixed> $options FormHelper::control() options
 */
$options ??= [];

if (str_starts_with(get_class($this->Form), 'BootstrapUI\\')) {
    echo $this->Form->control($field, $options);

    return;
}

$checkbox = ($options['type'] ?? null) === 'checkbox';
$label = $options['label'] ?? null;
if (is_string($label)) {
    $options['label'] = ['text' => $label, 'class' => $checkbox ? 'form-check-label' : 'form-label'];
}
$options += [
    'class' => $checkbox ? 'form-check-input' : 'form-control',
    'templates' => [
        'inputContainer' => $checkbox
            ? '<div class="form-check mb-3">{{content}}</div>'
            : '<div class="mb-3">{{content}}{{help}}</div>',
        'inputContainerError' => '<div class="mb-3">{{content}}{{error}}</div>',
        'error' => '<div class="invalid-feedback d-block">{{content}}</div>',
        'nestingLabel' => '{{hidden}}{{input}}<label{{attrs}}>{{text}}</label>',
    ],
];
if ($this->Form->isFieldError($field)) {
    $options['class'] .= ' is-invalid';
}
echo $this->Form->control($field, $options);
