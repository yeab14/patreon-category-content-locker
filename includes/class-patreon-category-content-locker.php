<?php
defined('ABSPATH') || exit;

class Patreon_Category_Content_Locker
{
    private static ?self $instance = null;

    public static function instance(): self
    {
        if (self::$instance === null) {
            self::$instance = new self();
            error_log('Patreon_Category_Content_Locker instance created');
        }
        return self::$instance;
    }

    private function __construct()
    {
        error_log('Patreon_Category_Content_Locker constructor called');

        add_filter('the_content', [$this, 'filter_content_by_custom_pledge'], 99);
        add_action('template_redirect', [$this, 'intercept_and_override_post_content']);

        add_action('category_add_form_fields', [$this, 'add_pledge_field_to_category_form']);
        add_action('category_edit_form_fields', [$this, 'edit_pledge_field_in_category_form'], 10, 2);
        add_action('created_category', [$this, 'save_category_pledge_meta']);
        add_action('edited_category', [$this, 'save_category_pledge_meta']);
    }

    /**
     * Filters the post content based on user's Patreon pledge
     */
    public function filter_content_by_custom_pledge(string $content): string
    {
        if (
            is_feed() ||
            (defined('DOING_AJAX') && DOING_AJAX) ||
            is_admin() ||
            !is_singular()
        ) {
            return $content;
        }

        global $post;
        $required_pledge = $this->get_highest_category_pledge($post->ID);
        $user_id = get_current_user_id();
        $user_pledge_cents = $user_id ? (int) get_user_meta($user_id, 'patreon_pledge_amount_cents', true) : 0;

        if ($required_pledge === 0 || $user_pledge_cents >= $required_pledge * 100) {
            return $content;
        }

        $teaser = $this->extract_teaser_from_content($post->post_content);
        $message = $this->build_access_restricted_message($user_pledge_cents / 100, $required_pledge);
        return $teaser . $message;
    }

    /**
     * Overrides the global $post->post_content if user pledge is insufficient
     */
    public function intercept_and_override_post_content(): void
    {
        if (!is_singular() || is_admin()) return;

        global $post;
        $required_pledge = $this->get_highest_category_pledge($post->ID);
        $user_id = get_current_user_id();
        $user_pledge_cents = $user_id ? (int) get_user_meta($user_id, 'patreon_pledge_amount_cents', true) : 0;

        if ($required_pledge > 0 && $user_pledge_cents < $required_pledge * 100) {
            $post->post_content = $this->extract_teaser_from_content($post->post_content);
        }
    }

    /**
     * Returns teaser content from raw post content, using more tag or block parsing
     */
    private function extract_teaser_from_content(string $content): string
    {
        if (function_exists('has_block') && has_block('core/more', $content)) {
            $blocks = parse_blocks($content);
            $teaser = '';
            foreach ($blocks as $block) {
                if ($block['blockName'] === 'core/more') break;
                $teaser .= render_block($block);
            }
            return $teaser;
        }

        if (strpos($content, '<!--more-->') !== false) {
            $parts = get_extended($content);
            return $parts['main'];
        }

        return wp_trim_words(wp_strip_all_tags($content), 55, '...');
    }

    /**
     * Gets the highest required Patreon pledge among the post's categories
     */
    private function get_highest_category_pledge(int $post_id): int
    {
        $categories = get_the_category($post_id);
        $max = 0;
        foreach ($categories as $cat) {
            $pledge = (int) get_term_meta($cat->term_id, 'patreon_level', true);
            $max = max($max, $pledge);
        }
        return $max;
    }

    /**
     * Renders the locked content message
     */
    private function build_access_restricted_message(float $user_pledge, int $required_pledge): string
    {
        return sprintf(
            '<div style="
                background: #fff4e5;
                border: 1px solid #ffcc80;
                color: #6f4e37;
                padding: 20px 25px;
                margin: 25px 0;
                border-radius: 8px;
                font-weight: 600;
                font-family: Arial, sans-serif;
                font-size: 1.1em;
                line-height: 1.4;
                box-shadow: 0 2px 6px rgba(0,0,0,0.1);
            ">
                <strong>Access Restricted:</strong> Your Patreon pledge of <strong>$%0.2f</strong> is less than the required <strong>$%d</strong> pledge to unlock this content.<br />
                Please consider increasing your pledge to access all exclusive content and support the creator.
            </div>',
            $user_pledge,
            $required_pledge
        );
    }

    /**
     * Add custom Patreon field when creating a new category
     */
    public function add_pledge_field_to_category_form(): void
    {
        ?>
        <div class="form-field term-group">
            <label for="patreon_level"><?php esc_html_e('Patreon Pledge Level ($)', 'patreon-category-content-locker'); ?></label>
            <input type="number" name="patreon_level" id="patreon_level" value="" min="0" step="1" />
            <p class="description"><?php esc_html_e('Minimum Patreon pledge amount required to unlock content in this category.', 'patreon-category-content-locker'); ?></p>
        </div>
        <?php
    }

    /**
     * Show custom field when editing a category
     */
    public function edit_pledge_field_in_category_form(object $term, string $taxonomy): void
    {
        $value = get_term_meta($term->term_id, 'patreon_level', true);
        ?>
        <tr class="form-field term-group-wrap">
            <th scope="row"><label for="patreon_level"><?php esc_html_e('Patreon Pledge Level ($)', 'patreon-category-content-locker'); ?></label></th>
            <td>
                <input type="number" name="patreon_level" id="patreon_level" value="<?php echo esc_attr($value); ?>" min="0" step="1" />
                <p class="description"><?php esc_html_e('Minimum Patreon pledge amount required to unlock content in this category.', 'patreon-category-content-locker'); ?></p>
            </td>
        </tr>
        <?php
    }

    /**
     * Save pledge meta when category is created/updated
     */
    public function save_category_pledge_meta(int $term_id): void
    {
        if (isset($_POST['patreon_level'])) {
            $pledge = (int) $_POST['patreon_level'];
            update_term_meta($term_id, 'patreon_level', $pledge);
        }
    }
}
