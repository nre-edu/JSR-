-- JSR · reference data (categories, rejection reasons, declarations, ad slots)
-- Declaration texts are policy draft 1 and still need legal review.
-- To change a declaration later, add a new version row in a new migration; do not edit rows authors have accepted.

INSERT INTO categories (slug, name_ar, name_en, needs_chief_approval, sort_order) VALUES
  ('med', 'الطب والعلوم الصحية', 'Medicine and Health Sciences', 1, 10),
  ('nurs', 'التمريض', 'Nursing', 1, 20),
  ('eng', 'الهندسة والتقنية', 'Engineering and Technology', 0, 30),
  ('cs', 'الحاسب والذكاء الاصطناعي', 'Computer Science and AI', 0, 40),
  ('nat', 'العلوم الطبيعية', 'Natural Sciences', 0, 50),
  ('math', 'الرياضيات والإحصاء', 'Mathematics and Statistics', 0, 60),
  ('soc', 'العلوم الاجتماعية والإنسانية', 'Social Sciences and Humanities', 0, 70),
  ('eco', 'الاقتصاد والإدارة', 'Economics and Management', 0, 80),
  ('edu', 'التربية والتعليم', 'Education', 0, 90);

INSERT INTO rejection_reasons (code, label_ar, label_en, sort_order) VALUES
  ('method', 'منهجية', 'Methodology', 10),
  ('design', 'تصميم الدراسة', 'Study design', 20),
  ('stats', 'إحصاء وتحليل', 'Statistics and analysis', 30),
  ('ethics', 'أخلاقيات', 'Ethics', 40),
  ('novel', 'ضعف الجدة', 'Lack of novelty', 50),
  ('scope', 'خارج النطاق', 'Out of scope', 60),
  ('write', 'لغة وعرض', 'Language and presentation', 70),
  ('claims', 'استنتاجات غير مدعومة', 'Unsupported conclusions', 80),
  ('other', 'أخرى', 'Other', 90);

INSERT INTO declarations (code, version, text_ar, text_en, track, is_required, sort_order) VALUES
  ('d1', 1, 'أقر بأني المؤلف المسؤول عن هذا البحث، وأتحمل مع المؤلفين المشاركين المسؤولية الكاملة عن محتواه ودقته.', 'I am the corresponding author and, with my co-authors, bear full responsibility for the content and accuracy of this work.', 'all', 1, 10),
  ('d2', 1, 'أقر بأن هذا البحث رُفض فعلًا من الجهة المذكورة، وأن المعلومات التي قدمتها عن الرفض صحيحة.', 'This work was genuinely rejected by the stated body, and the information I provided about the rejection is accurate.', 'rejected', 1, 20),
  ('d2i', 1, 'أقر بأن هذا العمل لم يُحكَّم ولم يُرسل لأي جهة نشر، وأني أعرضه فكرةً للنقاش لا نتيجةً علمية، وأن ما فيه من بيانات أو نتائج قد لا يكون حقيقيًا.', 'This work has not been peer reviewed or submitted anywhere; I present it as an idea for discussion, not a scientific result, and its data or results may not be real.', 'idea', 1, 30),
  ('d3', 1, 'أقر بأن جميع المؤلفين المشاركين اطلعوا على التقديم ووافقوا على النشر في هذه المنصة.', 'All co-authors have seen this submission and consented to its publication on this platform.', 'all', 1, 40),
  ('d4', 1, 'أقر بأني أملك حق نشر هذا العمل، وأنه لا ينتهك حقوق ملكية فكرية لأي طرف، وأن حقوقه لم تُنقل لجهة أخرى.', 'I hold the right to publish this work; it infringes no third-party intellectual property, and its rights have not been transferred.', 'all', 1, 50),
  ('d5', 1, 'أقر بأن البحث لا يتضمن بيانات شخصية تعرّف بأفراد، وأن أي بيانات بشرية جُمعت بموافقة أخلاقية أو صُرح بغيابها.', 'The work contains no personally identifiable data, and any human data was collected with ethical approval or its absence is declared.', 'all', 1, 60),
  ('d6', 1, 'أقر بأني أفصحت عن كل استخدام للذكاء الاصطناعي ودوره، وأن أي أداة ذكاء اصطناعي ليست مؤلفًا.', 'I have disclosed every use of AI and its role; no AI tool is listed as an author.', 'all', 1, 70),
  ('d7', 1, 'أفهم أن المنصة لا تحكّم البحث ولا تصادق على صحته، وأن نشره لا يعني اعتماده أو قبوله علميًا.', 'The platform does not peer review or validate this work; publication is not endorsement.', 'all', 1, 80),
  ('d8', 1, 'أوافق على نشر البحث مع شارة مساره («مرفوض سابقًا» أو «فكرة غير محكّمة») وملاحظة المحرر، وأعلم أن هذا قد يظهر في نتائج البحث باسمي.', 'I agree to publication with its track label (Previously rejected or Unreviewed idea) and editor''s note, which may appear in search results under my name.', 'all', 1, 90),
  ('d9', 1, 'أتعهد بتعويض المنصة عن أي مطالبة ناتجة عن مخالفة هذه الإقرارات، وأقبل حقها في إزالة البحث عند ثبوت المخالفة.', 'I will indemnify the platform against claims arising from a breach of these declarations, and accept removal if a breach is established.', 'all', 1, 100),
  ('d10', 1, 'أقر بأن قرار النشر أو الرفض يعود للمحرر وحده، وأن القرار نهائي ولا يلزم المنصة بذكر أسبابه.', 'The decision to publish or decline rests solely with the editor, is final, and the platform is not obliged to give reasons.', 'all', 1, 110);

INSERT INTO ad_slots (code, size, is_active) VALUES
  ('header_leaderboard', '970x90', 0),
  ('sidebar_box', '300x250', 0),
  ('in_feed', 'fluid', 0),
  ('in_article', 'fluid', 0),
  ('footer_banner', '728x90', 0);
