<?php
define('ABSPATH', __DIR__);
function sanitize_text_field(string $value): string { return trim(strip_tags($value)); }
function sanitize_textarea_field(string $value): string { return trim(strip_tags($value)); }
require __DIR__ . '/../equiviq-wordpress/includes/class-eqw-form-designer.php';

function expect(bool $condition, string $message): void {
    if (!$condition) { fwrite(STDERR, $message . PHP_EOL); exit(1); }
}

$meeting = EQW_Form_Designer::normalize(array(
    'kind' => 'meeting',
    'work_type' => 'incident',
    'subject_mode' => 'visitor',
    'contact_fields' => array('phone', 'unrecognized'),
));
expect($meeting['work_type'] === 'incident', 'Meeting forms must support incidents.');
expect($meeting['create_person'], 'Person creation must default to enabled.');
expect($meeting['subject_mode'] === 'template', 'Meeting forms must use the subject template.');
expect($meeting['contact_fields'] === array('given_name', 'phone', 'email'), 'Meeting forms must retain their minimum contact fields.');

$work = EQW_Form_Designer::normalize(array(
    'kind' => 'work',
    'access' => 'authenticated',
    'requester' => 'on_behalf',
    'create_person' => '0',
    'description_mode' => 'visitor',
    'questions' => array(
        array('label' => 'Building', 'type' => 'select', 'options' => "East\r\nWest\nEast", 'required' => '1'),
        array('label' => 'Additional notes', 'type' => 'textarea'),
        array('label' => 'Delete this', 'type' => 'radio', 'remove' => '1'),
    ),
));
expect($work['access'] === 'authenticated' && $work['requester'] === 'on_behalf', 'Work forms must retain their requester policy.');
expect(!$work['create_person'] && $work['description_mode'] === 'visitor', 'Work forms must honor independent workflow choices.');
expect(count($work['questions']) === 2, 'Removed questions must not remain in the form.');
expect($work['questions'][0]['required'] && $work['questions'][0]['options'] === array('East', 'West'), 'Choice questions must retain their ordered, distinct options.');

try {
    EQW_Form_Designer::normalize(array('questions' => array(array('label' => 'Building', 'type' => 'select'))));
    expect(false, 'A choice question with no options must be rejected.');
} catch (InvalidArgumentException $expected) {
    echo "Form designer checks passed.\n";
}
