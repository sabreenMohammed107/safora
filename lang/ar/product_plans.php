<?php

return [
    'eyebrow' => 'HACCP PLANS · BRANCH PRODUCTS',
    'title' => 'خطط الهاسب',
    'intro' => 'خطة هاسب لكل منتج من منتجات :branch: مراحله ومخطط تدفقه ومخاطر كل مرحلة (S×L) وحدودها الحرجة. أضف المنتج للفرع لتظهر خطته، وافتحها لعرضها وتخصيصها.',
    'all_branches' => 'كل الفروع',
    'count_branch' => 'خطط الفرع',
    'count_all' => 'خطط الفروع',
    'all_sectors' => 'كل القطاعات',
    'empty_search' => 'لا توجد خطط مطابقة للبحث.',
    'empty_products' => 'لا توجد منتجات في هذا الفرع بعد — خطط الهاسب تظهر لكل منتج تضيفه للفرع.',
    'choose_products' => 'اختيار منتجات الفرع',
    'steps' => ':count خطوة',
    'custom' => 'مخصصة لـ :branch',
    'outdated_badge' => 'تحديث من SAFORA',
    'open' => 'فتح خطة الهاسب',
    'open_hint' => '(جدول الخطة · مخطط التدفق · المراحل والحدود)',
    'flow_toggle' => 'مخطط التدفق ونقاط التحكم',
    'flow_hide' => 'إخفاء التفاصيل',
    'pending_validation' => 'الحدود في الخطة «معلقة للتثبت» حتى يعتمدها فريق سلامة الغذاء في منشأتك.',
    'choose_branch' => 'اختر فرعاً أولاً — لكل فرع نسخته من الخطة.',
    'back' => 'رجوع لخطط الهاسب',

    'show' => [
        'eyebrow' => 'HACCP PLAN',
        'branch_copy' => 'نسخة :branch',
        'last_edit' => 'آخر تعديل :date · :name',
        'safora_plan' => 'خطة SAFORA',
        'restore' => 'استعادة خطة SAFORA',
        'restore_confirm' => 'ستحذف تعديلات :branch على خطة :code وتعود الخطة كما أعدّها فريق SAFORA. سجلات الخطة المعبأة لا تتأثر.',
        'all_branches_note' => 'تعرض خطة SAFORA. كل فرع له نسخته من الخطة — اختر فرعاً من الشريط بالأعلى لعرض نسخته وتعديلها.',
        'safora_note' => 'هذه خطة SAFORA كما أعدّها الفريق.',
        'safora_note_edit' => 'أي تعديل (✏️) ينشئ نسخة خاصة بـ :branch، وخطة SAFORA لا تتأثر.',
        'copy_note' => 'هذه نسخة :branch. التعديلات تبقى في هذا الفرع، وخطة SAFORA لا تتأثر.',
        'outdated' => 'حدّث فريق SAFORA هذه الخطة بعد أن نسختها للفرع. نسختك لم تتغير.',
        'restore_updated' => 'استعادة نسخة SAFORA المحدثة',
        'document' => 'رقم الوثيقة',
        'activity' => 'النشاط',
        'read_only' => 'للعرض فقط: تعديل الخطة يحتاج صلاحية «إدارة خطط الهاسب» وفرعاً مفتوحاً ينتج هذا المنتج.',
    ],

    'stages' => [
        'delete_confirm' => 'حذف «:name» من خطة :code في :branch؟ خطة SAFORA لا تتأثر.',
        'add_after' => 'تضاف بعد',
        'save' => 'حفظ المرحلة',
    ],

    'hazards' => [
        'duplicate' => 'هذا الخطر مسجل في المرحلة بالفعل.',
        'delete_confirm' => 'حذف الخطر «:name» وحدوده من هذه المرحلة في :branch؟',
        'choose' => 'اختر الخطر',
    ],

    'limits' => [
        'delete_confirm' => 'حذف الحد «:name» من خطة الفرع؟',
        'any_deviation' => 'أي انحراف',
    ],

    'flash' => [
        'saved' => 'تم الحفظ في خطة :branch.',
        'deleted' => 'تم الحذف من خطة :branch.',
        'restored' => 'عادت خطة :code لنسخة SAFORA في :branch.',
    ],

    'overview' => [
        'from_plans' => 'من خطط هاسب منتجات :branch.',
        'products' => 'منتجات',
        'no_products' => 'لا توجد منتجات في هذا الفرع بعد.',
    ],

    'plan_hazards' => [
        'eyebrow' => 'HAZARDS · BRANCH PLANS',
        'title' => 'المخاطر',
        'intro' => 'كل خطر عام في خطط هاسب منتجات :branch: عدد المنتجات والمراحل، ومدى الشدة والاحتمال، وأعلى S×L، وتوزيع التصنيف، وأعلى المراحل خطورة.',
        'all_groups' => 'كل المجموعات',
        'products' => ':count منتجات',
        'stages' => ':count مراحل',
        'top_score' => 'أعلى S×L',
        'class_split' => 'التصنيف',
        'top_stages' => 'أعلى المراحل خطورة',
        'in_products' => 'في المنتجات',
        'saudi' => 'المخاطر المحددة (السجل السعودي)',
        'saudi_none' => 'لم يربط بأي خطر محدد بعد.',
        'more' => 'عرض كل المراحل (:count)',
        'less' => 'عرض أقل',
        'empty' => 'لا توجد مخاطر في خطط منتجات الفرع.',
    ],

    'plan_limits' => [
        'eyebrow' => 'CRITICAL LIMITS · BRANCH PLANS',
        'title' => 'الحدود الحرجة ودرجات الحرارة القياسية',
        'intro' => 'الحدود الحرجة في خطط هاسب منتجات :branch: ما يجب أن تظهره القراءة وما يعد انحرافاً. عدّل الحد من خطة منتجه (التعديل يحفظ في نسخة الفرع).',
        'with_value' => 'لها قيمة',
        'temperature_only' => 'درجات الحرارة فقط (°C)',
        'defaults_only' => 'الخيار الافتراضي فقط',
        'all_classes' => 'كل التصنيفات',
        'standard' => 'المطابق',
        'deviation' => 'الانحراف',
        'option' => 'البديل :index من :count',
        'edit_in_plan' => 'تعديل في الخطة',
        'empty' => 'لا توجد حدود حرجة مطابقة.',
    ],

    'plan_controls' => [
        'eyebrow' => 'CONTROL POINTS · BRANCH PLANS',
        'title' => 'نقاط التحكم (CCP / OPRP)',
        'intro' => 'كل خطر CCP أو OPRP في خطط هاسب منتجات :branch، مع مرحلته وحده الحرج.',
        'all' => 'الكل',
        'empty' => 'لا توجد نقاط CCP أو OPRP في خطط منتجات الفرع.',
    ],
];
