<?php

/*
|--------------------------------------------------------------------------
| LMS application settings
|--------------------------------------------------------------------------
| Upload limits are in kilobytes (the unit Laravel's "max" rule uses).
| Remember that PHP itself must also allow these sizes: raise
| upload_max_filesize and post_max_size in php.ini for large videos.
*/

return [

    // Shown to users who need help (System Settings → General). Empty = not shown.
    'support_email' => env('LMS_SUPPORT_EMAIL'),

    // Platform defaults for dates and language (System Settings → Date & time / Language).
    // Organizations and users can choose their own.
    'display' => [
        'timezone' => env('LMS_DISPLAY_TIMEZONE', env('APP_TIMEZONE', 'UTC')),
        'date_format' => 'M j, Y',
        'time_format' => 'g:i A',
        'locale' => env('APP_LOCALE', 'en'),
        'languages' => ['en'],
    ],

    // Fonts an organization can pick (Settings → Branding). Loaded from fonts.bunny.net.
    'fonts' => [
        'figtree' => ['name' => 'Figtree (default)', 'family' => 'Figtree', 'weights' => '400,500,600,700'],
        'inter' => ['name' => 'Inter', 'family' => 'Inter', 'weights' => '400,500,600,700'],
        'poppins' => ['name' => 'Poppins', 'family' => 'Poppins', 'weights' => '400,500,600,700'],
        'roboto' => ['name' => 'Roboto', 'family' => 'Roboto', 'weights' => '400,500,700'],
        'open-sans' => ['name' => 'Open Sans', 'family' => 'Open Sans', 'weights' => '400,500,600,700'],
        'lato' => ['name' => 'Lato', 'family' => 'Lato', 'weights' => '400,700'],
        'nunito' => ['name' => 'Nunito', 'family' => 'Nunito', 'weights' => '400,500,600,700'],
        'montserrat' => ['name' => 'Montserrat', 'family' => 'Montserrat', 'weights' => '400,500,600,700'],
        'merriweather' => ['name' => 'Merriweather (serif)', 'family' => 'Merriweather', 'weights' => '400,700', 'serif' => true],
        'noto-sans' => ['name' => 'Noto Sans', 'family' => 'Noto Sans', 'weights' => '400,500,600,700'],
    ],

    // Phase 13.1 Gamification defaults. Organizations change these in Settings → Gamification.
    'gamification' => [
        'enabled' => true,
        'show_leaderboard' => true,      // students can see the leaderboard
        'points' => [
            'lesson_completed' => 10,
            'quiz_passed' => 20,
            'quiz_perfect' => 10,        // bonus for 100%
            'assignment_on_time' => 15,
            'course_completed' => 100,
            'forum_post' => 2,           // new topic or reply, max forum_daily_cap points a day
            'forum_answer' => 15,        // your reply marked as the answer
            'live_class_attended' => 10, // present or late at a live class
        ],
        'forum_daily_cap' => 10,
        // [min points, name]; the first must start at 0.
        'levels' => [
            [0, 'Beginner'], [100, 'Learner'], [250, 'Explorer'], [500, 'Achiever'],
            [1000, 'Scholar'], [2000, 'Expert'], [3500, 'Master'], [5000, 'Legend'],
        ],
    ],

    'uploads' => [
        'disk' => env('MEDIA_DISK', 'public'),

        'max_kb' => [
            'thumbnail' => (int) env('LMS_MAX_THUMBNAIL_KB', 2048),      // 2 MB
            'image' => (int) env('LMS_MAX_IMAGE_KB', 5120),              // 5 MB
            'pdf' => (int) env('LMS_MAX_PDF_KB', 10240),                 // 10 MB
            'video' => (int) env('LMS_MAX_VIDEO_KB', 512000),            // 500 MB
            'logo' => (int) env('LMS_MAX_LOGO_KB', 2048),                // 2 MB
            'avatar' => (int) env('LMS_MAX_AVATAR_KB', 2048),            // 2 MB
            'import' => (int) env('LMS_MAX_IMPORT_KB', 4096),            // 4 MB
        ],

        'video_mimes' => 'mp4,mov,avi,mkv,webm',
        'image_mimes' => 'jpeg,jpg,png,gif,webp',
    ],

    // Images larger than this are scaled down (aspect ratio kept) on upload.
    'image_optimization' => [
        'enabled' => (bool) env('LMS_OPTIMIZE_IMAGES', true),
        'quality' => (int) env('LMS_IMAGE_QUALITY', 82),
        'max_width' => [
            'course_thumbnail' => 1280,
            'lesson_image' => 1920,
            'question_image' => 1200,
            'logo' => 600,
            'avatar' => 400,
        ],
    ],

    // Storage quota shown on the Media page (per organization, in MB). 0 = unlimited.
    'storage_quota_mb' => (int) env('LMS_STORAGE_QUOTA_MB', 10240),

    'questions' => [
        'types' => [
            'multiple_choice' => 'Multiple Choice',
            'true_false' => 'True / False',
            'short_answer' => 'Short Answer',
            'essay' => 'Essay / Long Answer',
        ],
        'difficulties' => [
            'easy' => 'Easy',
            'medium' => 'Medium',
            'hard' => 'Hard',
        ],
    ],

    'enrollment' => [
        // Students can enroll themselves in free, published courses.
        // Paid courses are always enrolled by an admin until payments are added.
        'self_enroll' => (bool) env('LMS_SELF_ENROLL', true),
    ],

    'certificates' => [
        // Issue a certificate automatically when a student completes a course.
        'enabled' => (bool) env('LMS_CERTIFICATES', true),
    ],

    'lesson_types' => [
        'video' => 'Video',
        'text' => 'Text / Article',
        'pdf' => 'PDF Document',
        'link' => 'External Link',
        'quiz' => 'Quiz',
        'assignment' => 'Assignment',
    ],

    // Shown next to prices and revenue (e.g. ₹, $, €). Used by course forms and analytics.
    'currency_symbol' => env('LMS_CURRENCY_SYMBOL', '$'),

    // Default currency for organizations that haven't chosen one (Settings → Payments).
    'currency' => env('LMS_CURRENCY', 'INR'),

    'assignments' => [
        // File types students may upload when the teacher doesn't set a list.
        'default_extensions' => env('LMS_ASSIGNMENT_EXTENSIONS', 'pdf,doc,docx,ppt,pptx,xls,xlsx,txt,zip,jpg,jpeg,png'),
        // Largest single file a teacher can allow (KB). Each assignment sets its own limit up to this.
        'max_file_kb' => (int) env('LMS_ASSIGNMENT_MAX_FILE_KB', 20480),   // 20 MB
        'max_files' => 5,
        // Teacher resource file (brief / template) limit
        'max_resource_kb' => (int) env('LMS_ASSIGNMENT_MAX_RESOURCE_KB', 20480),
    ],
];
