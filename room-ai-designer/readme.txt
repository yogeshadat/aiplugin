=== Room AI Designer ===
Contributors: room-ai-designer
Tags: ai, image editing, interior design, room design, shortcode
Requires at least: 6.2
Requires PHP: 8.1
Tested up to: 6.8
Stable tag: 1.0.0
License: GPLv2 or later

Upload room photos, optional curtain or cloth references, and a free-form text command to generate AI-edited room designs.

== Description ==

Room AI Designer adds a front-end shortcode for AI-powered room image editing.

Visitors can:

* Upload a required room image.
* Upload optional curtain, cloth, product, or inspiration reference images.
* Enter any custom text command, such as "Add beige blackout curtains on the back wall behind the bed."
* Generate an edited image using OpenAI image editing.

The plugin stores original uploads, references, and generated results in the WordPress Media Library under:

* wp-content/uploads/ai-designs/originals/
* wp-content/uploads/ai-designs/references/
* wp-content/uploads/ai-designs/results/

No external application server is required.

== Installation ==

1. Copy the `room-ai-designer` folder into `wp-content/plugins/`.
2. Activate "Room AI Designer" in the WordPress admin.
3. Go to Settings > Room AI Designer.
4. Add an OpenAI API key.
5. Add `[room_ai_designer]` to any page or post.

== Hosting Requirements ==

* PHP 8.1 or newer.
* WordPress 6.2 or newer.
* Outbound HTTPS requests enabled.
* cURL enabled is recommended.
* WordPress upload size configured for the room/reference image sizes you expect.
* 256 MB memory minimum, 512 MB preferred for large image uploads.

== Shortcode ==

Basic:

`[room_ai_designer]`

With custom labels:

`[room_ai_designer title="Design my room" button="Create image"]`

== REST Endpoint ==

The shortcode submits to:

`POST /wp-json/room-ai/v1/generate`

Multipart fields:

* `room_image` - required JPG, PNG, or WebP image.
* `reference_images[]` - optional JPG, PNG, or WebP images, up to 3.
* `prompt` - required free-form design command.

Successful response:

`
{
  "success": true,
  "image_url": "https://example.com/wp-content/uploads/ai-designs/results/room-ai-result.jpg",
  "generated_image": { "id": 123, "url": "..." },
  "room_image": { "id": 121, "url": "..." },
  "reference_images": [],
  "revised_prompt": ""
}
`

== AI Provider ==

The plugin calls the OpenAI image edits endpoint by default:

`https://api.openai.com/v1/images/edits`

Default settings:

* Model: `gpt-image-1`
* Size: `1024x1024`
* Quality: `auto`
* Output format: `png`

Advanced users can point requests to a compatible proxy or provider with:

`
add_filter( 'room_ai_designer_openai_endpoint', function () {
    return 'https://your-compatible-endpoint.example/v1/images/edits';
} );
`

== Access Control ==

By default, the generator endpoint is public so logged-out visitors can use the shortcode.

To restrict access, add a permission filter in a small site plugin or theme:

`
add_filter( 'room_ai_designer_rest_permission', function ( $allowed, $request ) {
    return is_user_logged_in();
}, 10, 2 );
`

This is also where you can add membership checks, captcha verification, rate limiting, or credit limits.

== Notes ==

The best results come from image editing/inpainting-capable models because the AI must preserve furniture, understand room geometry, and place requested items such as curtains on the correct wall.
