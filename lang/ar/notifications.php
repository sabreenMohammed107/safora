<?php

return [
    'title' => 'الإشعارات',
    'intro' => 'ما يخصك من تحديثات: طلبات واعتمادات وقرارات على الحسابات.',
    'empty' => 'لا توجد إشعارات بعد.',
    'mark_all' => 'تعليم الكل كمقروء',
    'view_all' => 'عرض كل الإشعارات',
    'new' => 'جديد',
    'unread' => '{1} :count جديد|[2,*] :count جديدة',
    'messages' => [
        'client_registered' => 'عميل جديد بانتظار الاعتماد: :company (:source).',
        'product_requested' => 'طلب منتج جديد «:name» من :company.',
        'violation_reported' => 'مخالفة جديدة :code في :branch (:location) — بانتظار الإجراء التصحيحي.',
        'violation_resolved' => 'تم تسجيل الإجراء التصحيحي للمخالفة :code وإغلاقها.',
        'product_request_approved' => 'تم اعتماد طلب المنتج «:name» وأُضيف لفرعك.',
        'product_request_rejected' => 'رُفض طلب المنتج «:name».',
        'client_approved' => 'تم اعتماد حساب :company — ادفع الاشتراك لتفعيل بوابتك.',
        'client_paid' => 'دفع العميل :company اشتراكه (:cycle، :amount) — البوابة مفعّلة.',
        'agent_client_paid' => 'دفع عميلك :company اشتراكه (:cycle، :amount).',
        'payment_recorded' => 'تم تأكيد دفع اشتراك :company — بوابتك مفعّلة. مرحباً بك في SAFORA.',
        'agent_client_approved' => 'تم اعتماد عميلك :company.',
        'agent_client_rejected' => 'رُفض عميلك :company.',
        'agent_client_suspended' => 'تم إيقاف حساب عميلك :company.',
        'agent_client_reactivated' => 'أعيد تفعيل حساب عميلك :company.',
        'unknown' => 'إشعار جديد.',
    ],
];
