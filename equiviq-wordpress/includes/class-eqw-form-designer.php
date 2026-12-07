<?php
if (!defined('ABSPATH')) { exit; }

final class EQW_Form_Designer {
    private const POST_TYPE = 'eqw_intake_form';
    private const META = '_eqw_intake_config';
    private const PAGE = 'eqw-intake-forms';
    private const KINDS = array('lead' => 'Lead collection', 'meeting' => 'Meeting request', 'work' => 'Work submission');
    private const WORK_TYPES = array('ticket' => 'Ticket', 'task' => 'Task', 'incident' => 'Incident');
    private const CONTACT_FIELDS = array('given_name' => 'Given name', 'surname' => 'Surname', 'company' => 'Company', 'phone' => 'Phone', 'email' => 'Email');
    private const QUESTION_TYPES = array('text' => 'Short text', 'textarea' => 'Long text', 'select' => 'Dropdown', 'radio' => 'Radio buttons', 'checkboxes' => 'Checkboxes');

    private const DEFAULTS = array(
        'kind' => 'lead',
        'work_type' => 'ticket',
        'access' => 'public',
        'requester' => 'account',
        'create_person' => true,
        'subject_mode' => 'template',
        'description_mode' => 'template',
        'subject_template' => '',
        'description_template' => '',
        'contact_fields' => array('given_name', 'email'),
        'questions' => array(),
    );

    public static function init(): void {
        register_post_type(self::POST_TYPE, array('public' => false, 'rewrite' => false, 'query_var' => false));
    }

    public static function menu(): void {
        add_submenu_page('equiviq-wordpress', 'Form Designer', 'Form Designer', 'manage_options', self::PAGE, array(__CLASS__, 'page'));
    }

    private static function url(int $form_id = 0): string {
        $url = admin_url('admin.php?page=' . self::PAGE);
        return $form_id ? add_query_arg('form', $form_id, $url) : $url;
    }

    private static function choice(array $input, string $key, array $choices): string {
        $value = $input[$key] ?? null;
        return is_string($value) && in_array($value, $choices, true) ? $value : self::DEFAULTS[$key];
    }

    private static function string_value(array $input, string $key): string {
        return is_string($input[$key] ?? null) ? $input[$key] : '';
    }

    public static function normalize(array $input): array {
        $kind = self::choice($input, 'kind', array_keys(self::KINDS));
        $requested_fields = (array) ($input['contact_fields'] ?? array());
        $contact_fields = array();
        foreach (self::CONTACT_FIELDS as $field => $label) {
            if (in_array($field, $requested_fields, true) || ($kind !== 'work' && in_array($field, array('given_name', 'email'), true))) {
                $contact_fields[] = $field;
            }
        }
        return array(
            'kind' => $kind,
            'work_type' => self::choice($input, 'work_type', array_keys(self::WORK_TYPES)),
            'access' => self::choice($input, 'access', array('public', 'authenticated')),
            'requester' => self::choice($input, 'requester', array('account', 'on_behalf')),
            'create_person' => ($input['create_person'] ?? '1') === '1',
            'subject_mode' => $kind === 'work' ? self::choice($input, 'subject_mode', array('template', 'visitor')) : 'template',
            'description_mode' => $kind === 'work' ? self::choice($input, 'description_mode', array('template', 'visitor')) : 'template',
            'subject_template' => sanitize_text_field(self::string_value($input, 'subject_template')),
            'description_template' => sanitize_textarea_field(self::string_value($input, 'description_template')),
            'contact_fields' => $contact_fields,
            'questions' => self::normalize_questions((array) ($input['questions'] ?? array())),
        );
    }

    private static function normalize_questions(array $rows): array {
        $questions = array();
        foreach (array_slice($rows, 0, 50) as $row) {
            if (!is_array($row) || !empty($row['remove'])) { continue; }
            $label = sanitize_text_field(self::string_value($row, 'label'));
            $type = self::string_value($row, 'type');
            if ($label === '' || !isset(self::QUESTION_TYPES[$type])) { continue; }
            $options = array();
            if (in_array($type, array('select', 'radio', 'checkboxes'), true)) {
                foreach (array_slice(preg_split('/\R/', self::string_value($row, 'options')), 0, 50) as $option) {
                    $option = sanitize_text_field($option);
                    if ($option !== '' && !in_array($option, $options, true)) { $options[] = $option; }
                }
                if (!$options) { throw new InvalidArgumentException('Enter at least one option for each choice question.'); }
            }
            $questions[] = array(
                'label' => $label,
                'type' => $type,
                'required' => ($row['required'] ?? '') === '1',
                'options' => $options,
            );
        }
        return $questions;
    }

    public static function save(): void {
        if (!current_user_can('manage_options')) { wp_die('Access denied.', '', array('response' => 403)); }
        check_admin_referer('eqw_save_intake_form');
        $input = wp_unslash($_POST);
        $id = absint(self::string_value($input, 'form_id'));
        if ($id && get_post_type($id) !== self::POST_TYPE) { wp_die('Form not found.', '', array('response' => 404)); }
        $title = sanitize_text_field(self::string_value($input, 'title'));
        if ($title === '') { wp_die('Enter a form name.', '', array('response' => 400)); }
        try {
            $config = self::normalize($input);
        } catch (InvalidArgumentException $exception) {
            wp_die(esc_html($exception->getMessage()), '', array('response' => 400, 'back_link' => true));
        }
        $result = wp_insert_post(array(
            'ID' => $id,
            'post_type' => self::POST_TYPE,
            'post_status' => 'draft',
            'post_title' => wp_slash($title),
        ), true);
        if (is_wp_error($result) || !$result) { wp_die('The form could not be saved.', '', array('response' => 500)); }
        update_post_meta($result, self::META, wp_slash($config));
        wp_safe_redirect(add_query_arg('saved', '1', self::url($result)));
        exit;
    }

    private static function select(string $name, string $label, array $options, string $value, string $id = ''): void {
        $id = $id ?: 'eqw-' . $name;
        printf('<p><label for="%s">%s</label><br><select id="%s" name="%s">', esc_attr($id), esc_html($label), esc_attr($id), esc_attr($name));
        foreach ($options as $key => $text) {
            printf('<option value="%s"%s>%s</option>', esc_attr($key), selected($value, $key, false), esc_html($text));
        }
        echo '</select></p>';
    }

    public static function page(): void {
        if (!current_user_can('manage_options')) { return; }
        $id = absint(self::string_value($_GET, 'form'));
        $form = $id && get_post_type($id) === self::POST_TYPE ? get_post($id) : null;
        $config = $form ? get_post_meta($form->ID, self::META, true) : array();
        $config = (is_array($config) ? $config : array()) + self::DEFAULTS;
        ?>
        <div class="wrap">
            <h1>Form Designer</h1>
            <?php if (isset($_GET['saved']) && $form) : ?>
                <div class="notice notice-success"><p>Form draft saved.</p></div>
            <?php endif; ?>
            <p><a href="<?php echo esc_url(self::url()); ?>">New form</a></p>
            <?php $forms = get_posts(array('post_type' => self::POST_TYPE, 'post_status' => 'draft', 'numberposts' => -1, 'orderby' => 'title', 'order' => 'ASC')); ?>
            <?php if ($forms) : ?>
                <ul aria-label="Saved form drafts">
                    <?php foreach ($forms as $saved) : ?>
                        <li><a href="<?php echo esc_url(self::url($saved->ID)); ?>"><?php echo esc_html($saved->post_title); ?></a></li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
            <h2><?php echo $form ? 'Edit form draft' : 'Create a form draft'; ?></h2>
            <form action="<?php echo esc_url(admin_url('admin-post.php')); ?>" method="post">
                <input type="hidden" name="action" value="eqw_save_intake_form">
                <input type="hidden" name="form_id" value="<?php echo esc_attr($form ? $form->ID : 0); ?>">
                <?php wp_nonce_field('eqw_save_intake_form'); ?>
                <p><label for="eqw-form-title">Form name</label><br>
                    <input class="regular-text" id="eqw-form-title" name="title" required value="<?php echo esc_attr($form ? $form->post_title : ''); ?>">
                </p>
                <?php self::select('kind', 'Form purpose', self::KINDS, $config['kind']); ?>
                <?php self::select('access', 'Who can submit?', array('public' => 'Public', 'authenticated' => 'WordPress sign-in required'), $config['access']); ?>
                <fieldset>
                    <legend><strong>Contact fields</strong></legend>
                    <p>Given name and email are always required for lead and meeting request forms.</p>
                    <?php foreach (self::CONTACT_FIELDS as $key => $label) : ?>
                        <label><input type="checkbox" name="contact_fields[]" value="<?php echo esc_attr($key); ?>" <?php checked(in_array($key, $config['contact_fields'], true)); ?>> <?php echo esc_html($label); ?></label><br>
                    <?php endforeach; ?>
                </fieldset>
                <h3>Submission Workflow</h3>
                <?php self::select('work_type', 'Work item type', self::WORK_TYPES, $config['work_type']); ?>
                <?php self::select('requester', 'Requester for signed-in forms', array('account' => 'Use the signed-in WordPress account', 'on_behalf' => 'Allow submission on someone else’s behalf'), $config['requester']); ?>
                <input type="hidden" name="create_person" value="0">
                <p><label><input type="checkbox" name="create_person" value="1" <?php checked($config['create_person']); ?>> Create a Person record if Equiviq finds no match</label></p>
                <p>Lead and meeting request forms always use templates. Standalone work forms can also accept a subject or description from the visitor.</p>
                <?php self::select('subject_mode', 'Subject source', array('template' => 'Form template', 'visitor' => 'Visitor input'), $config['subject_mode']); ?>
                <p><label for="eqw-subject-template">Subject template</label><br>
                    <input class="regular-text" id="eqw-subject-template" name="subject_template" value="<?php echo esc_attr($config['subject_template']); ?>">
                </p>
                <?php self::select('description_mode', 'Description source', array('template' => 'Form template', 'visitor' => 'Visitor input'), $config['description_mode']); ?>
                <p><label for="eqw-description-template">Description template</label><br>
                    <textarea class="large-text" rows="5" id="eqw-description-template" name="description_template"><?php echo esc_textarea($config['description_template']); ?></textarea>
                </p>
                <h3>Custom questions</h3>
                <p>Enter one option per line for dropdowns, radio buttons, and checkboxes. Save the draft to add another question.</p>
                <?php
                $questions = $config['questions'];
                if (count($questions) < 50) { $questions[] = array('label' => '', 'type' => 'text', 'required' => false, 'options' => array()); }
                foreach ($questions as $index => $question) :
                    $name = 'questions[' . $index . ']';
                    $prefix = 'eqw-question-' . $index;
                    ?>
                    <fieldset>
                        <legend><strong><?php echo $question['label'] === '' ? 'Add a question' : esc_html($question['label']); ?></strong></legend>
                        <p><label for="<?php echo esc_attr($prefix . '-label'); ?>">Question label</label><br>
                            <input class="regular-text" id="<?php echo esc_attr($prefix . '-label'); ?>" name="<?php echo esc_attr($name . '[label]'); ?>" value="<?php echo esc_attr($question['label']); ?>">
                        </p>
                        <?php self::select($name . '[type]', 'Answer type', self::QUESTION_TYPES, $question['type'], $prefix . '-type'); ?>
                        <p><label for="<?php echo esc_attr($prefix . '-options'); ?>">Options</label><br>
                            <textarea id="<?php echo esc_attr($prefix . '-options'); ?>" name="<?php echo esc_attr($name . '[options]'); ?>" rows="3"><?php echo esc_textarea(implode("\n", $question['options'])); ?></textarea>
                        </p>
                        <p><label><input type="checkbox" name="<?php echo esc_attr($name . '[required]'); ?>" value="1" <?php checked($question['required']); ?>> Required</label>
                            <?php if ($question['label'] !== '') : ?>
                                <label><input type="checkbox" name="<?php echo esc_attr($name . '[remove]'); ?>" value="1"> Remove on save</label>
                            <?php endif; ?>
                        </p>
                    </fieldset>
                <?php endforeach; ?>
                <?php submit_button('Save form draft'); ?>
            </form>
        </div>
        <?php
    }
}
