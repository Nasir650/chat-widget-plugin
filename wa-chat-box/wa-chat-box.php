<?php
/**
 * Plugin Name: WA Chat Box
 * Description: Minimal, dependency-free WhatsApp chat bubble. Adds a floating button and chat panel that opens your wa.me link.
 * Version: 1.0.0
 * Author: Your Name
 * License: GPL-2.0+
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: wa-chatbox
 */
if (!defined('ABSPATH')) exit;

define('WA_CHATBOX_VERSION', '1.0.0');

function wa_chatbox_default_options() {
    return [
        'enabled'     => 1,
        'link'        => 'https://wa.me/919999999999',
        'name'        => 'Alice',
        'avatar'      => 'https://randomuser.me/api/portraits/women/66.jpg',
        'status'      => 'Typically replies within an hour',
        'text'        => "Hey There 👋<br><br>I'm here to help, so let me know what's up and I'll be happy to find a solution 🤓",
        'button_text' => 'Need Help?',
    ];
}

function wa_chatbox_get_options() {
    $defaults = wa_chatbox_default_options();
    $opts = get_option('wa_chatbox_options', []);
    if (!is_array($opts)) $opts = [];
    $opts = array_merge($defaults, $opts);

    // Prepare safe options for JS
    $out = [
        'link' => esc_url_raw($opts['link']),
        'user' => [
            'name'   => sanitize_text_field($opts['name']),
            'avatar' => esc_url_raw($opts['avatar']),
            'status' => sanitize_text_field($opts['status']),
        ],
        'text'        => wp_kses($opts['text'], ['br' => [], 'strong' => [], 'em' => [], 'a' => ['href'=>[], 'rel'=>[], 'target'=>[]]]),
        'button_text' => sanitize_text_field($opts['button_text']),
    ];

    $out = apply_filters('wa_chatbox_options', $out);
    return [$opts['enabled'], $out];
}

// Front-end: inline JS only (no separate files)
add_action('wp_enqueue_scripts', function () {
    if (is_admin()) return;

    list($enabled, $opts) = wa_chatbox_get_options();
    $enabled = apply_filters('wa_chatbox_enabled', (bool)$enabled);
    if (!$enabled) return;

    $handle = 'wa-chatbox';
    // Register a no-src handle to attach inline JS in footer
    wp_register_script($handle, '', [], WA_CHATBOX_VERSION, true);

    // Pass options to the front-end
    wp_add_inline_script(
        $handle,
        'window.WA_CHATBOX_OPTS = ' . wp_json_encode($opts, JSON_UNESCAPED_UNICODE) . ';',
        'before'
    );

    // The entire widget JS inline
    wp_add_inline_script($handle, wa_chatbox_js(), 'after');
    wp_enqueue_script($handle);
});

// Admin settings page
add_action('admin_menu', function () {
    add_options_page('WA Chat Box', 'WA Chat Box', 'manage_options', 'wa-chatbox', 'wa_chatbox_render_settings_page');
});

add_action('admin_init', function () {
    register_setting('wa_chatbox_group', 'wa_chatbox_options', [
        'type'              => 'array',
        'sanitize_callback' => 'wa_chatbox_sanitize_options',
        'default'           => wa_chatbox_default_options(),
    ]);

    add_settings_section('wa_chatbox_section', '', '__return_false', 'wa-chatbox');

    add_settings_field('enabled', 'Enable',            'wa_chatbox_field_enabled',       'wa-chatbox', 'wa_chatbox_section');
    add_settings_field('link', 'WhatsApp Link',        'wa_chatbox_field_link',          'wa-chatbox', 'wa_chatbox_section');
    add_settings_field('name', 'Agent Name',           'wa_chatbox_field_name',          'wa-chatbox', 'wa_chatbox_section');
    add_settings_field('avatar', 'Avatar URL',         'wa_chatbox_field_avatar',        'wa-chatbox', 'wa_chatbox_section');
    add_settings_field('status', 'Status',             'wa_chatbox_field_status',        'wa-chatbox', 'wa_chatbox_section');
    add_settings_field('text', 'Greeting Text',        'wa_chatbox_field_text',          'wa-chatbox', 'wa_chatbox_section');
    add_settings_field('button_text', 'Button Label',  'wa_chatbox_field_button_text',   'wa-chatbox', 'wa_chatbox_section');
});

function wa_chatbox_sanitize_options($input) {
    $defaults = wa_chatbox_default_options();
    $out = [];

    $out['enabled'] = isset($input['enabled']) ? 1 : 0;

    // Allow entering a phone number; convert to wa.me link
    $link = trim($input['link'] ?? '');
    if ($link && preg_match('/^\+?\d[\d\s\-()]{6,}$/', $link)) {
        $digits = preg_replace('/\D+/', '', $link);
        $link = 'https://wa.me/' . $digits;
    }
    $out['link']        = esc_url_raw($link ?: $defaults['link']);
    $out['name']        = sanitize_text_field($input['name'] ?? $defaults['name']);
    $out['avatar']      = esc_url_raw($input['avatar'] ?? $defaults['avatar']);
    $out['status']      = sanitize_text_field($input['status'] ?? $defaults['status']);
    $allowed            = ['br' => [], 'strong' => [], 'em' => [], 'a' => ['href'=>[], 'rel'=>[], 'target'=>[]]];
    $out['text']        = wp_kses($input['text'] ?? $defaults['text'], $allowed);
    $out['button_text'] = sanitize_text_field($input['button_text'] ?? $defaults['button_text']);

    return $out;
}

function wa_chatbox_render_settings_page() {
    if (!current_user_can('manage_options')) return;
    ?>
    <div class="wrap">
        <h1>WA Chat Box</h1>
        <form method="post" action="options.php">
            <?php settings_fields('wa_chatbox_group'); ?>
            <?php do_settings_sections('wa-chatbox'); ?>
            <?php submit_button(); ?>
        </form>
        <p style="margin-top:14px;color:#555;">
            Tip: You can enter either a full wa.me URL (e.g. https://wa.me/1234567890) or just a phone number; numbers will be converted automatically.
        </p>
    </div>
    <?php
}

function wa_chatbox_field_enabled() {
    $opts = get_option('wa_chatbox_options', wa_chatbox_default_options());
    ?>
    <label>
        <input type="checkbox" name="wa_chatbox_options[enabled]" value="1" <?php checked(!empty($opts['enabled'])); ?> />
        Show on front-end
    </label>
    <?php
}
function wa_chatbox_field_link() {
    $opts = get_option('wa_chatbox_options', wa_chatbox_default_options());
    ?>
    <input type="text" class="regular-text" name="wa_chatbox_options[link]" value="<?php echo esc_attr($opts['link']); ?>" placeholder="https://wa.me/1234567890 or phone number">
    <?php
}
function wa_chatbox_field_name() {
    $opts = get_option('wa_chatbox_options', wa_chatbox_default_options());
    ?>
    <input type="text" class="regular-text" name="wa_chatbox_options[name]" value="<?php echo esc_attr($opts['name']); ?>">
    <?php
}
function wa_chatbox_field_avatar() {
    $opts = get_option('wa_chatbox_options', wa_chatbox_default_options());
    ?>
    <input type="url" class="regular-text" name="wa_chatbox_options[avatar]" value="<?php echo esc_attr($opts['avatar']); ?>">
    <?php
}
function wa_chatbox_field_status() {
    $opts = get_option('wa_chatbox_options', wa_chatbox_default_options());
    ?>
    <input type="text" class="regular-text" name="wa_chatbox_options[status]" value="<?php echo esc_attr($opts['status']); ?>">
    <?php
}
function wa_chatbox_field_text() {
    $opts = get_option('wa_chatbox_options', wa_chatbox_default_options());
    ?>
    <textarea class="large-text" rows="5" name="wa_chatbox_options[text]"><?php echo esc_textarea($opts['text']); ?></textarea>
    <?php
}
function wa_chatbox_field_button_text() {
    $opts = get_option('wa_chatbox_options', wa_chatbox_default_options());
    ?>
    <input type="text" class="regular-text" name="wa_chatbox_options[button_text]" value="<?php echo esc_attr($opts['button_text']); ?>">
    <?php
}

// Optional: quick link to settings on Plugins screen
add_filter('plugin_action_links_' . plugin_basename(__FILE__), function ($links) {
    $links[] = '<a href="' . esc_url(admin_url('options-general.php?page=wa-chatbox')) . '">Settings</a>';
    return $links;
});

function wa_chatbox_js() {
    // Entire widget JS as a nowdoc for safe inlining
    return <<<'JS'
(() => {
  // Minimal, dependency-free WhatsApp Chat Box
  class WAChatBox {
    constructor(opts = {}) {
      const defaults = {
        link: "https://wa.me/919999999999",
        user: {
          name: "Alice",
          avatar: "https://randomuser.me/api/portraits/women/66.jpg",
          status: "Typically replies within an hour",
        },
        text: "Hey There 👋<br><br>I'm here to help, so let me know what's up and I'll be happy to find a solution 🤓",
        button_text: "Need Help?",
      };
      this.opts = this._merge(defaults, opts);
      this._render();
    }

    _merge(a, b) {
      const out = { ...a };
      for (const k in b) {
        if (b[k] && typeof b[k] === "object" && !Array.isArray(b[k])) {
          out[k] = this._merge(a[k] || {}, b[k]);
        } else {
          out[k] = b[k];
        }
      }
      return out;
    }

    _timeHM() {
      const d = new Date();
      const hh = String(d.getHours()).padStart(2, "0");
      const mm = String(d.getMinutes()).padStart(2, "0");
      return `${hh}:${mm}`;
    }

    _whatsappIcon(color = "currentColor") {
      // Uses currentColor by default so you can style via CSS
      return `
        <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 90 90" width="20" height="20" fill="${color}" aria-hidden="true" focusable="false">
          <path d="M90,43.841c0,24.213-19.779,43.841-44.182,43.841c-7.747,0-15.025-1.98-21.357-5.455L0,90l7.975-23.522
          c-4.023-6.606-6.34-14.354-6.34-22.637C1.635,19.628,21.416,0,45.818,0C70.223,0,90,19.628,90,43.841z M45.818,6.982
          c-20.484,0-37.146,16.535-37.146,36.859c0,8.065,2.629,15.534,7.076,21.61L11.107,79.14l14.275-4.537
          c5.865,3.851,12.891,6.097,20.437,6.097c20.481,0,37.146-16.533,37.146-36.857S66.301,6.982,45.818,6.982z M68.129,53.938
          c-0.273-0.447-0.994-0.717-2.076-1.254c-1.084-0.537-6.41-3.138-7.4-3.495c-0.993-0.358-1.717-0.538-2.438,0.537
          c-0.721,1.076-2.797,3.495-3.43,4.212c-0.632,0.719-1.263,0.809-2.347,0.271c-1.082-0.537-4.571-1.673-8.708-5.333
          c-3.219-2.848-5.393-6.364-6.025-7.441c-0.631-1.075-0.066-1.656,0.475-2.191c0.488-0.482,1.084-1.255,1.625-1.882
          c0.543-0.628,0.723-1.075,1.082-1.793c0.363-0.717,0.182-1.344-0.09-1.883c-0.27-0.537-2.438-5.825-3.34-7.977
          c-0.902-2.15-1.803-1.792-2.436-1.792c-0.631,0-1.354-0.09-2.076-0.09c-0.722,0-1.896,0.269-2.889,1.344
          c-0.992,1.076-3.789,3.676-3.789,8.963c0,5.288,3.879,10.397,4.422,11.113c0.541,0.716,7.49,11.92,18.5,16.223
          C58.2,65.771,58.2,64.336,60.186,64.156c1.984-0.179,6.406-2.599,7.312-5.107C68.398,56.537,68.398,54.386,68.129,53.938z"></path>
        </svg>`;
    }

    _closeIcon() {
      return `
        <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" width="18" height="18" fill="none" aria-hidden="true">
          <path d="M16 8L8 16M8 8L16 16" stroke="#999" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"/>
        </svg>
      `;
    }

    _render() {
      const host = document.createElement("div");
      const shadow = host.attachShadow({ mode: "open" });

      const time = this._timeHM();
      const hasLabel = !!this.opts.button_text;

      shadow.innerHTML = `
        <style>
          :host {
            position: fixed;
            right: 16px;
            bottom: 16px;
            z-index: 2147483647;
            font-family: ui-sans-serif, system-ui, -apple-system, Segoe UI, Roboto, Ubuntu, Cantarell, "Helvetica Neue", Arial, "Noto Sans", "Segoe UI Emoji", "Apple Color Emoji";
          }

          .wrap {
            position: relative;
            display: flex;
            flex-direction: column;
            align-items: flex-end;
            gap: 10px;
          }

          .panel {
            width: 368px;
            max-width: calc(100vw - 24px);
            background: #fff;
            border-radius: 12px;
            box-shadow: 0 10px 30px rgba(0,0,0,.15);
            overflow: hidden;
            opacity: 0;
            transform: translate3d(0, 24px, 0);
            pointer-events: none;
            transition: transform .35s ease, opacity .35s ease;
          }
          .panel.open {
            opacity: 1;
            transform: translate3d(0, 0, 0);
            pointer-events: auto;
          }

          .header {
            display: flex;
            align-items: center;
            gap: 12px;
            padding: 12px 14px;
            position: relative;
            background: #fff;
          }
          .avatar {
            position: relative;
            width: 56px;
            height: 56px;
            border-radius: 50%;
            overflow: hidden;
            flex: 0 0 56px;
          }
          .avatar img {
            width: 100%;
            height: 100%;
            object-fit: cover;
            display: block;
          }
          .presence {
            position: absolute;
            bottom: 2px;
            right: 2px;
            width: 10px;
            height: 10px;
            border-radius: 50%;
            border: 2px solid #fff;
            background: #22c55e;
          }
          .meta {
            display: grid;
            gap: 2px;
          }
          .name {
            font-weight: 700;
            color: #1d2129;
          }
          .status {
            font-size: 13px;
            color: #4b5563;
          }
          .close {
            margin-left: auto;
            cursor: pointer;
            opacity: .8;
            transition: opacity .2s ease;
          }
          .close:hover { opacity: 1; }

          .chat-area {
            position: relative;
            background: #E6DDD4;
            padding: 18px;
          }
          .bubble {
            max-width: 90%;
            background: #fff;
            border-radius: 8px 8px 8px 0;
            padding: 8px 12px;
            box-shadow: 0 1px 0.5px rgba(0,0,0,.13);
            font-size: 14px;
            color: #111;
            transform-origin: top left;
            transition: opacity .3s ease, margin-left .3s ease;
          }
          .bubble .bubble-name {
            font-weight: 700;
            font-size: 12px;
            color: rgba(0,0,0,.45);
            margin-bottom: 4px;
          }
          .bubble .bubble-msg { line-height: 1.35; }
          .bubble .bubble-time {
            margin-top: 4px;
            font-size: 12px;
            color: rgba(17,17,17, .55);
            text-align: right;
          }

          .footer {
            padding: 12px 14px 16px 14px;
            background: #fff;
          }
          .cta {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            background: #00C962;
            color: #fff;
            font-weight: 700;
            border: 0;
            border-radius: 22px;
            padding: 10px 14px;
            cursor: pointer;
            text-decoration: none;
            transition: filter .15s ease;
            -webkit-tap-highlight-color: transparent;
          }
          .cta:hover { filter: brightness(0.95); }
          .cta svg { flex: 0 0 auto; }

          .fab {
            display: inline-flex;
            align-items: center;
            gap: 10px;
            background: #000;
            color: #fff;
            border-radius: 9999px;
            padding: 8px 12px;
            cursor: pointer;
            position: relative;
            user-select: none;
          }
          .fab .icon {
            width: 22px; height: 22px;
            display: grid; place-items: center;
          }
          .fab .label {
            display: ${hasLabel ? "inline-flex" : "none"};
            font-weight: 600;
            padding-right: 2px;
          }
          .badge {
            position: absolute;
            top: -2px;
            right: -2px;
            width: 10px;
            height: 10px;
            background: #ff0000;
            border-radius: 50%;
          }

          @media (max-width: 420px) {
            .panel { width: calc(100vw - 24px); }
          }
        </style>

        <div class="wrap">
          <div class="panel" part="panel" data-panel>
            <div class="header">
              <div class="avatar">
                <img src="${this.opts.user.avatar}" alt="${this._esc(this.opts.user.name)}">
                <span class="presence" aria-hidden="true"></span>
              </div>
              <div class="meta">
                <div class="name">${this._esc(this.opts.user.name)}</div>
                <div class="status">${this._esc(this.opts.user.status)}</div>
              </div>
              <div class="close" title="Close" data-toggle>${this._closeIcon()}</div>
            </div>

            <div class="chat-area">
              <div class="bubble" data-bubble>
                <div class="bubble-name">${this._esc(this.opts.user.name)}</div>
                <div class="bubble-msg">${this.opts.text}</div>
                <div class="bubble-time">${time}</div>
              </div>
            </div>

            <div class="footer">
              <a class="cta" data-open-wa href="${this._esc(this.opts.link)}" target="_blank" rel="noopener">
                ${this._whatsappIcon("#fff")}
                <span>Start Chat</span>
              </a>
            </div>
          </div>

          <div class="fab" data-toggle title="Chat on WhatsApp">
            <span class="icon">${this._whatsappIcon("#fff")}</span>
            <span class="label">${this._esc(this.opts.button_text || "")}</span>
            <span class="badge" aria-hidden="true"></span>
          </div>
        </div>
      `;

      document.body.appendChild(host);
      this.host = host;
      this.shadow = shadow;

      // Elements
      this.panelEl = shadow.querySelector("[data-panel]");
      this.toggleEls = shadow.querySelectorAll("[data-toggle]");
      this.openWaEl = shadow.querySelector("[data-open-wa]");
      this.bubbleEl = shadow.querySelector("[data-bubble]");

      // Events
      this.toggleEls.forEach(el => el.addEventListener("click", () => this.toggle()));
      this.openWaEl.addEventListener("click", (e) => {
        e.preventDefault();
        const w = 600, h = 600;
        const dualScreenLeft = window.screenLeft !== undefined ? window.screenLeft : window.screenX;
        const dualScreenTop = window.screenTop !== undefined ? window.screenTop : window.screenY;
        const width = window.innerWidth || document.documentElement.clientWidth || screen.width;
        const height = window.innerHeight || document.documentElement.clientHeight || screen.height;
        const left = (width - w) / 2 + dualScreenLeft;
        const top = (height - h) / 2 + dualScreenTop;
        window.open(this.opts.link, "wa_popup", `width=${w},height=${h},top=${top},left=${left}`);
      });
    }

    _esc(str = "") {
      return String(str).replace(/[&<>"']/g, s => ({
        "&": "&amp;", "<": "&lt;", ">": "&gt;", '"': "&quot;", "'": "&#039;"
      })[s]);
    }

    open() {
      if (!this.panelEl.classList.contains("open")) {
        this.panelEl.classList.add("open");
      }
    }

    close() {
      this.panelEl.classList.remove("open");
    }

    toggle() {
      this.panelEl.classList.toggle("open");
    }

    destroy() {
      this.host?.remove();
      this.host = null;
      this.shadow = null;
    }
  }

  // Expose globally
  window.WAChatBox = WAChatBox;

  // Auto-init if options are provided by WordPress
  function autoInit() {
    if (window.__waChatBoxInstance) return;
    const opts = window.WA_CHATBOX_OPTS || null;
    if (opts) window.__waChatBoxInstance = new WAChatBox(opts);
  }
  if (document.readyState === "loading") {
    document.addEventListener("DOMContentLoaded", autoInit);
  } else {
    autoInit();
  }
})();
JS;
}