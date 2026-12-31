<?php
/**
 * Plugin Name: Form Input Masks for Elementor Form
 * Plugin URI: https://coolplugins.net/
 * Description: Form Input Masks for Elementor Form creates a custom control in the field advanced tab for customizing your fields with masks. This plugin requires Elementor Pro (Form Widget).
 * Author: Cool Plugins
 * Author URI: https://coolplugins.net/?utm_source=fim_plugin&utm_medium=inside&utm_campaign=author_page&utm_content=plugins_list
 * Version: 2.7.4
 * Requires at least: 5.5
 * Requires PHP: 7.4
 * Text Domain: form-masks-for-elementor
 * License: GPL-2.0+
 * License URI: http://www.gnu.org/licenses/gpl-2.0.txt
 * Requires Plugins: elementor
 * Elementor tested up to: 4.2.1
 * Elementor Pro tested up to: 4.2.1
 */

//phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound
 if ( ! defined( 'ABSPATH' ) ) {
	header( 'Status: 403 Forbidden' );
	header( 'HTTP/1.1 403 Forbidden' );
	exit();
}

define( 'FME_VERSION', '2.7.4' );
define( 'FME_FILE', __FILE__ );
define( 'FME_PLUGIN_BASE', plugin_basename( FME_FILE ) );
define( 'FME_PHP_MINIMUM_VERSION', '7.4' );
define( 'FME_WP_MINIMUM_VERSION', '5.5' );
define( 'FME_PLUGIN_PATH', plugin_dir_path( __FILE__ ) );
define( 'FME_PLUGIN_URL', plugin_dir_url( __FILE__ ) );
define( 'FME_FEEDBACK_URL', 'https://feedback.coolplugins.net/' );



register_activation_hook( __FILE__, array( 'Form_Masks_For_Elementor', 'fme_activate' ) );
register_deactivation_hook( __FILE__, array( 'Form_Masks_For_Elementor', 'fme_deactivate' ) );

if ( ! function_exists( 'is_plugin_active' ) ) {
    include_once ABSPATH . 'wp-admin/includes/plugin.php';
}

//phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedClassFound
class Form_Masks_For_Elementor {
    /**
     * Plugin instance.
     */
    private static $instance = null;

    /**
     * Constructor.
     */
    private function __construct() {
        if ( $this->check_requirements() ) {
            $this->initialize_plugin();
			add_action( 'activated_plugin', array( $this, 'fme_plugin_redirection' ) );

            add_filter( 'plugin_action_links_' . plugin_basename( __FILE__ ), array( $this, 'fme_pro_plugin_demo_link' ) );

            add_filter( 'plugin_action_links_' . plugin_basename( __FILE__ ), array( $this, 'fme_plugin_settings_link' ) );

			

			add_filter( 'plugin_row_meta', [ $this, 'plugin_row_meta' ], 10, 2 );

			add_action( 'plugins_loaded',array($this,'plugin_loads'));

            $this->includes();
        }
    }

    private function is_field_enabled($field_key) {
			$enabled_elements = get_option('cfkef_enabled_elements', array());
			return in_array(sanitize_key($field_key), array_map('sanitize_key', $enabled_elements));
		}


    public function plugin_loads(){

        if ( did_action( 'elementor/loaded' ) && class_exists( '\Elementor\Plugin' ) ) {

			require_once FME_PLUGIN_PATH . '/admin/marketing/fme-marketing-common.php';
		}

        add_action('cpfm_register_notice', function () {
            
            if (!class_exists('\CPFM_Feedback_Notice') || !current_user_can('manage_options')) {
                return;
            }

            $notice = [

                'title'          => __('Elementor Form Addons by Cool Plugins', 'form-masks-for-elementor'),
                'message'        => __('Help us make this plugin more compatible with your site by sharing non-sensitive site data.', 'form-masks-for-elementor'),
                'pages'          => ['cool-formkit','cfkef-entries','cool-formkit&tab=recaptcha-settings'],
                'always_show_on' => ['cool-formkit','cfkef-entries','cool-formkit&tab=recaptcha-settings'], // This enables auto-show
                'plugin_name'    => 'fme',
                'i18n'           => [
                    'panel_title'       => __('Help Improve Plugins', 'form-masks-for-elementor'),
                    'yes_label'         => __("Yes, it's OK", 'form-masks-for-elementor'),
                    'no_label'          => __('No, Thanks', 'form-masks-for-elementor'),
                    'more_info'         => __('More info', 'form-masks-for-elementor'),
                    'consent_intro'     => __("Opt in to receive email updates about security improvements, new features, helpful tutorials, and occasional special offers. We'll collect:", 'form-masks-for-elementor'),
                    'consent_item_site' => __('Your website home URL and WordPress admin email.', 'form-masks-for-elementor'),
                    'consent_link'      => __('Click here', 'form-masks-for-elementor'),
                ],
            ];

            \CPFM_Feedback_Notice::cpfm_register_notice('cool_forms', $notice);

                if (!isset($GLOBALS['cool_plugins_feedback'])) {
                    //phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound	
                    $GLOBALS['cool_plugins_feedback'] = [];
                }
                //phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound
                $GLOBALS['cool_plugins_feedback']['cool_forms'][] = $notice;
           
        });

        add_action('init', array($this, 'register_cpfm_deactivation_feedback'), 999);
        add_action('init', array($this, 'register_cpfm_review'), 999);
        
        add_action('cpfm_after_opt_in_fme', function($category) {
            if ($category === 'cool_forms') {
                update_option( 'cfef_usage_share_data', 'on' );
                if ( class_exists( '\CPFM_Usage_Cron' ) ) {
                    \CPFM_Usage_Cron::cpfm_schedule_event( 'fme_extra_data_update' );
                }
                do_action( 'fme_extra_data_update' );
            }
        });

        add_action('cpfm_after_opt_out_fme', function($category) {
            if ($category === 'cool_forms') {
                update_option( 'cfef_usage_share_data', '' );
                wp_clear_scheduled_hook( 'fme_extra_data_update' );
            }
        });
	}

    /**
     * Register Form Input Masks for Elementor Form with the shared CPFM review framework.
     *
     * @return void
     */
    public function register_cpfm_review() {
        if ( ! is_admin() ) {
            return;
        }

        if ( ! class_exists( '\CPFM_Review' ) ) {
            $review_file = FME_PLUGIN_PATH . 'admin/cpfm-feedback/class-cpfm-review.php';
            if ( file_exists( $review_file ) ) {
                require_once $review_file;
            }
        }

        if ( ! class_exists( '\CPFM_Review' ) ) {
            return;
        }

        $name = __( 'Form Input Masks for Elementor Form', 'form-masks-for-elementor' );

        \CPFM_Review::cpfm_register(
            array(
                'id'          => 'fme',
                'plugin_file' => defined( 'FME_FILE' ) ? FME_FILE : '',
                'plugin_name' => $name,
                'review_url'  => 'https://wordpress.org/support/plugin/form-masks-for-elementor/reviews/#new-post',
                'capability'  => 'update_plugins',
                'own_screens' => array( 'elementor_page_cool-formkit' ),
                'trigger'     => array(
                    'type'  => 'install_age',
                    'hours' => 72,
                ),
                'notice'      => array(
                    'enabled'  => true,
                    'template' => 'two_step',
                    'screens'  => array( 'plugins', 'elementor_page_cool-formkit' ),
                ),
                'row'         => array(
                    'enabled' => true,
                ),
                'legacy'      => array(
                    'done_options'  => array(
                        'fme_elementor_notice_dismiss' => 'yes',
                    ),
                    'install_dates' => array( 'fme-installDate', 'fme-install-date' ),
                    'mirror_write'  => array(
                        'fme_elementor_notice_dismiss' => 'yes',
                    ),
                ),
                'i18n'        => array(
                    /* translators: %s: plugin name. */
                    'like_question' => sprintf( __( 'Do you like the %s plugin?', 'form-masks-for-elementor' ), $name ),
                    'yes_button'    => __( 'Yes, I like it', 'form-masks-for-elementor' ),
                    'dismiss_link'  => __( 'Not good, dismiss', 'form-masks-for-elementor' ),
                    'later_link'    => __( 'Ask me later', 'form-masks-for-elementor' ),
                    'thanks_line'   => __( 'That is great to hear! A quick review on WordPress.org would really help us.', 'form-masks-for-elementor' ),
                    'submit_button' => __( 'Submit review', 'form-masks-for-elementor' ),
                    'no_link'       => __( 'I do not like it, dismiss', 'form-masks-for-elementor' ),
                    'row_question'  => __( 'Do you like this plugin?', 'form-masks-for-elementor' ),
                    /* translators: %s: plugin name. */
                    'inline_title'  => sprintf( __( 'Enjoying %s?', 'form-masks-for-elementor' ), $name ),
                    'inline_text'   => __( 'A short review helps other site owners find it.', 'form-masks-for-elementor' ),
                    'close_label'   => __( 'Close', 'form-masks-for-elementor' ),
                ),
            )
        );
    }

    /**
     * Register Form Input Masks for Elementor Form with the shared CPFM deactivation survey.
     *
     * @return void
     */
    public function register_cpfm_deactivation_feedback() {
        if ( ! is_admin() || ! class_exists( '\CPFM_Deactivation_Feedback' ) ) {
            return;
        }

        \CPFM_Deactivation_Feedback::cpfm_register(
            array(
                'id'                     => 'fme',
                'slug'                   => 'form-masks-for-elementor',
                'plugin_name'            => 'Form Input Masks for Elementor Form',
                'version'                => defined( 'FME_VERSION' ) ? FME_VERSION : '',
                'api'                    => defined( 'FME_FEEDBACK_URL' ) ? FME_FEEDBACK_URL : 'https://feedback.coolplugins.net/',
                'site_key'               => '14',
                'install_date_option'    => 'fme-install-date',
                'initial_version_option' => 'fme-v',
                'reasons'                => array(
                    'not_working'  => array(
                        'title'       => __( "The plugin isn't working", 'form-masks-for-elementor' ),
                        'placeholder' => __( 'Which problem did you run into? We read every reply.', 'form-masks-for-elementor' ),
                    ),
                    'not_expected' => array(
                        'title'       => __( "It didn't do what I expected", 'form-masks-for-elementor' ),
                        'placeholder' => __( 'What were you hoping it would do?', 'form-masks-for-elementor' ),
                    ),
                    'found_better' => array(
                        'title'       => __( 'I found a better plugin', 'form-masks-for-elementor' ),
                        'placeholder' => __( 'Mind sharing which one?', 'form-masks-for-elementor' ),
                    ),
                    'temporary'    => array(
                        'title'       => __( "It's a temporary deactivation", 'form-masks-for-elementor' ),
                        'placeholder' => '',
                    ),
                    'other'        => array(
                        'title'       => __( 'Another reason', 'form-masks-for-elementor' ),
                        'placeholder' => __( 'Please tell us more', 'form-masks-for-elementor' ),
                    ),
                ),
                'i18n'                   => array(
                    'title'        => __( 'Before you go…', 'form-masks-for-elementor' ),
                    /* translators: %s: plugin name (bold). */
                    'intro'        => __( 'What made you deactivate %s? Your answer helps us fix it.', 'form-masks-for-elementor' ),
                    'submit'       => __( 'Submit & Deactivate', 'form-masks-for-elementor' ),
                    'skip'         => __( 'Skip & Deactivate', 'form-masks-for-elementor' ),
                    'deactivating' => __( 'Deactivating…', 'form-masks-for-elementor' ),
                    'pick_reason'  => __( 'Please choose a reason.', 'form-masks-for-elementor' ),
                    'pick_note'    => __( 'Please share details before submitting.', 'form-masks-for-elementor' ),
                    'close_label'  => __( 'Close', 'form-masks-for-elementor' ),
                    /* translators: %s: company name. */
                    'byline'       => __( 'A plugin by %s', 'form-masks-for-elementor' ),
                    'consent'      => __( 'Submitting shares your reason plus your site URL, admin email and basic environment details (PHP, WordPress, active plugins). Skip & Deactivate sends nothing.', 'form-masks-for-elementor' ),
                ),
            )
        );
    }

    private function includes() {

        if ( ! defined( 'CPFM_DIR' ) ) {
            define( 'CPFM_DIR', FME_PLUGIN_PATH . 'admin/cpfm-feedback/' );
        }
        if ( ! defined( 'CPFM_URL' ) ) {
            define( 'CPFM_URL', FME_PLUGIN_URL . 'admin/cpfm-feedback/' );
        }
        require_once FME_PLUGIN_PATH . 'admin/cpfm-feedback/cron/class-cron.php';
        if ( class_exists( '\CPFM_Usage_Cron' ) ) {
            \CPFM_Usage_Cron::cpfm_register(
                array(
                    'id'                     => 'fme',
                    'plugin_name'            => 'Form Input Masks for Elementor Form',
                    'version'                => defined( 'FME_VERSION' ) ? FME_VERSION : '',
                    'api'                    => defined( 'FME_FEEDBACK_URL' ) ? FME_FEEDBACK_URL : 'https://feedback.coolplugins.net/',
                    'cron_hook'              => 'fme_extra_data_update',
                    'consent_callback'       => static function () {
                        return 'on' === get_option( 'cfef_usage_share_data' );
                    },
                    'install_date_option'    => 'fme-install-date',
                    'initial_version_option' => 'fme-v',
                    'site_key'               => '14',
                )
            );
        }
	}

    /**
     * Singleton instance.
     *
     * @return self
     */
    public static function instance() {
        if ( null === self::$instance ) {
            self::$instance = new self();
        }

        return self::$instance;
    }

	public function fme_plugin_redirection($plugin){

		if ( is_plugin_active( 'cool-formkit-for-elementor-forms/cool-formkit-for-elementor-forms.php' ) ) {
			return false;
		}

		if ( $plugin == plugin_basename( __FILE__ ) ) {
			wp_safe_redirect( esc_url_raw( admin_url( 'admin.php?page=cool-formkit' ) ) );
			exit;
		}	
	}

	public function fme_pro_plugin_demo_link($links){
		$get_pro_link = '<a href="https://coolformkit.com/pricing/?utm_source=fim_plugin&utm_medium=inside&utm_campaign=get_pro&utm_content=plugins_list" style="font-weight: bold; color: green;" target="_blank">Get Pro</a>';
		array_unshift( $links, $get_pro_link );
		return $links;
	}

    public function fme_plugin_settings_link($links){

        $settings_link = '<a href="' . esc_url( admin_url( 'admin.php?page=cool-formkit' ) ) . '">Settings</a>';
		array_unshift( $links, $settings_link );
		return $links;

	}

    /**
     * Check requirements for PHP and WordPress versions.
     *
     * @return bool
     */
    private function check_requirements() {
        if ( ! version_compare( PHP_VERSION, FME_PHP_MINIMUM_VERSION, '>=' ) ) {
            add_action( 'admin_notices', [ $this, 'admin_notice_php_version_fail' ] );
            return false;
        }

        if ( ! version_compare( get_bloginfo( 'version' ), FME_WP_MINIMUM_VERSION, '>=' ) ) {
            add_action( 'admin_notices', [ $this, 'admin_notice_wp_version_fail' ] );
            return false;
        }

		if ( is_plugin_active( 'cool-formkit-for-elementor-forms/cool-formkit-for-elementor-forms.php' ) ) {
			return false;
		}

        return true;
    }

    /**
     * Initialize the plugin.
     */
    private function initialize_plugin() {

        if($this->is_field_enabled('form_input_mask')){

            require_once FME_PLUGIN_PATH . 'includes/class-fme-plugin.php';
            FME\Includes\FME_Plugin::instance();

            if(!is_plugin_active( 'mask-form-elementor/index.php' )){


                if ( is_plugin_active( 'elementor-pro/elementor-pro.php' ) || is_plugin_active( 'pro-elements/pro-elements.php' ) ) {
					// After `elementor/init`, core services (e.g. experiments) are initialized; on `elementor/loaded` they are often still null.
					if ( did_action( 'elementor/init' ) ) {
						$this->load_atomic_form_addon();
					} else {
						add_action( 'elementor/init', array( $this, 'load_atomic_form_addon' ), 20 );
					}
				}
            }
        }


        if(!is_plugin_active( 'extensions-for-elementor-form/extensions-for-elementor-form.php' )){
            require_once FME_PLUGIN_PATH . '/includes/class-fme-elementor-page.php';
            new FME_Elementor_Page();
        }


		if ( is_admin() ) {
			$cpfm_loader = FME_PLUGIN_PATH . 'admin/cpfm-feedback/class-cpfm-loader.php';
			if ( file_exists( $cpfm_loader ) ) {
				require_once $cpfm_loader;
				if ( class_exists( '\CPFM_Loader' ) ) {
					\CPFM_Loader::load();
				}
			}
		}
    }

    public function load_atomic_form_addon() {
        if ( ! is_plugin_active( 'elementor-pro/elementor-pro.php' ) && ! is_plugin_active( 'pro-elements/pro-elements.php' ) ) {
            return;
        }

        if ( ! did_action( 'elementor/init' ) || ! class_exists( '\Elementor\Plugin' ) ) {
            return;
        }

        $elementor = \Elementor\Plugin::$instance;
        if ( ! $elementor ) {
            return;
        }

        $experiments = isset( $elementor->experiments ) ? $elementor->experiments : null;
        if ( ! self::are_elementor_atomic_form_experiments_active( $experiments ) ) {
            return;
        }

        require_once FME_PLUGIN_PATH . '/includes/atomic-form-addon-loader.php';
        new FME\Includes\Atomic_Form_Addon_Loader();
    }

    private static function are_elementor_atomic_form_experiments_active( $experiments ): bool {
        if ( ! $experiments || ! is_object( $experiments ) || ! method_exists( $experiments, 'is_feature_active' ) ) {
            return false;
        }

        return $experiments->is_feature_active( 'e_atomic_elements' )
            && $experiments->is_feature_active( 'e_pro_atomic_form' );
    }

    /**
     * Admin notice for PHP version failure.
     */
    public function admin_notice_php_version_fail() {
        $message = sprintf(
            /* translators: %1$s: Plugin name. %2$s: Minimum PHP version. */
            esc_html__( '%1$s requires PHP version %2$s or greater.', 'form-masks-for-elementor' ),
            '<strong>Form Input Masks for Elementor Form</strong>',
            FME_PHP_MINIMUM_VERSION
        );

        $html_message = sprintf( '<div class="notice notice-error"><p>%1$s</p></div>', $message );
        echo wp_kses_post( $html_message );
    }

    /**
     * Admin notice for WordPress version failure.
     */
    public function admin_notice_wp_version_fail() {
        $message = sprintf(
            /* translators: %1$s: Plugin name. %2$s: Minimum WordPress version. */
            esc_html__( '%1$s requires WordPress version %2$s or greater.', 'form-masks-for-elementor' ),
            '<strong>Form Input Masks for Elementor Form</strong>',
            FME_WP_MINIMUM_VERSION
        );

        $html_message = sprintf( '<div class="notice notice-error"><p>%1$s</p></div>', $message );
        echo wp_kses_post( $html_message );
    }

	public static function fme_activate(){
		update_option( 'fme-v', FME_VERSION );
		update_option( 'fme-type', 'FREE' );
		update_option( 'fme-installDate', gmdate( 'Y-m-d h:i:s' ) );


        if(!get_option( 'fme-install-date' ) ) {
				add_option( 'fme-install-date', gmdate('Y-m-d h:i:s') );
        	}


			$settings       = get_option('cfef_usage_share_data');

			
			if (!empty($settings) || $settings === 'on'){
				
				static::fme_cron_job_init();
			}
	}

    public static function fme_cron_job_init()
		{
			if ( class_exists( '\CPFM_Usage_Cron' ) ) {
				\CPFM_Usage_Cron::cpfm_schedule_event( 'fme_extra_data_update' );
			} elseif ( ! wp_next_scheduled( 'fme_extra_data_update' ) ) {
				wp_schedule_event( time(), 'every_30_days', 'fme_extra_data_update' );
			}
		}

	public static function fme_deactivate(){

        if (wp_next_scheduled('fme_extra_data_update')) {
            	wp_clear_scheduled_hook('fme_extra_data_update');
        }
	}


    public function plugin_row_meta( $plugin_meta, $plugin_file ) {
			if ( FME_PLUGIN_BASE === $plugin_file ) {
				$row_meta = [
					'docs' => '<a href="https://coolplugins.net/add-input-masks-elementor-form/?utm_source=fim_plugin&utm_medium=inside&utm_campaign=docs&utm_content=plugins_list" aria-label="' . esc_attr( esc_html__( 'Country Code Documentation', 'form-masks-for-elementor' ) ) . '" target="_blank">' . esc_html__( 'Docs & FAQs', 'form-masks-for-elementor' ) . '</a>'
				];

				$plugin_meta = array_merge( $plugin_meta, $row_meta );
			}

			return $plugin_meta;

		}
}

// Initialize the plugin.
Form_Masks_For_Elementor::instance();
