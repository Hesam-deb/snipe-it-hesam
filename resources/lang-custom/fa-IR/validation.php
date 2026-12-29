<?php

return [
    'boolean' => 'فیلد :attribute باید درست یا نادرست باشد.',
    'confirmed' => 'تاییدیه فیلد :attribute مطابقت ندارد.',
    'distinct' => 'مقدار :attribute تکراری است.',
    'enum' => ':attribute انتخاب‌شده معتبر نیست.',
    'exists' => ':attribute انتخاب‌شده معتبر نیست.',
    'filled' => 'فیلد :attribute باید مقدار داشته باشد.',
    'in' => ':attribute انتخاب‌شده معتبر نیست.',
    'not_in' => ':attribute انتخاب‌شده معتبر نیست.',
    'password' => [
        'uncompromised' => ':attribute وارد شده در یک نشت اطلاعاتی دیده شده است. لطفا :attribute متفاوتی انتخاب کنید.',
    ],
    'present' => 'فیلد :attribute باید وجود داشته باشد.',
    'required' => 'فیلد :attribute الزامی است.',
    'required_if' => 'وقتی :other برابر :value است، فیلد :attribute الزامی است.',
    'required_unless' => 'فیلد :attribute الزامی است، مگر این که :other یکی از :values باشد.',
    'required_with' => 'وقتی :values وارد شده است، فیلد :attribute الزامی است.',
    'required_without' => 'وقتی :values وارد نشده است، فیلد :attribute الزامی است.',
    'required_without_all' => 'وقتی هیچ‌یک از :values وارد نشده است، فیلد :attribute الزامی است.',
    'string' => ':attribute باید متن باشد.',
    'unique_undeleted' => ':attribute باید یکتا باشد.',
    'non_circular' => ':attribute نباید ارجاع حلقه‌ای بسازد.',
    'disallow_same_pwd_as_user_fields' => 'رمز عبور نمی‌تواند همان آدرس ایمیل باشد.',
    'unique' => 'این :attribute قبلا ثبت شده است.',
    'uploaded' => 'بارگذاری :attribute انجام نشد.',
    'asset_tag_pattern_placeholder' => 'الگوی شماره اموال باید حداقل شامل یکی از متغیرهای :placeholders باشد، در غیر این صورت به هر دارایی همگام‌شده برچسب یکسانی اختصاص می‌یابد و فقط اولین دارایی ذخیره خواهد شد.',
    'safe_branding_css' => [
        'backslash' => 'فیلد :attribute نمی‌تواند نویسه‌های گریز با بک‌اسلش داشته باشد.',
        'control_bytes' => 'فیلد :attribute نمی‌تواند نویسه‌های کنترلی داشته باشد.',
        'custom_properties' => 'فیلد :attribute نمی‌تواند متغیر CSS تعریف کند.',
        'import' => 'فیلد :attribute نمی‌تواند @import داشته باشد. استایل‌های لازم را از صفحه تنظیمات ظاهر بارگذاری کنید.',
        'image_functions' => 'فیلد :attribute نمی‌تواند از image()، image-set() یا cross-fade() استفاده کند. برای تصویرهای همین سایت از url() استفاده کنید.',
        'url_value' => 'مقدار url() در فیلد :attribute باید مسیر نسبی روی همین سایت باشد، نه نشانی کامل.',
    ],
    'css_color' => 'فیلد :attribute باید یک رنگ معتبر CSS باشد (hex، rgb، rgba، hsl یا hsla).',
    'image_svg_sanitize_failed' => 'پاک‌سازی امن این فایل SVG ممکن نشد. دوباره از آن خروجی بگیرید یا تصویر دیگری بارگذاری کنید.',
    'custom' => [
        'alpha_space' => 'فیلد :attribute نویسه غیرمجاز دارد.',
        'custom_field_not_found' => 'به نظر می‌رسد این فیلد وجود ندارد، لطفا نام فیلدهای سفارشی خود را دوباره بررسی کنید.',
    ],
    'attributes' => [
        'asset_tags.*' => 'شماره اموال',
    ],
    'generic' => [
        'email' => 'لطفا یک آدرس ایمیل معتبر وارد کنید',
    ],
];
