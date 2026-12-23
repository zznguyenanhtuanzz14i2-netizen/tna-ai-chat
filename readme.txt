=== Tuấn Nguyễn AI Chat ===
Contributors: tuannguyenads
Requires at least: 6.0
Requires PHP: 7.4
Stable tag: 1.2.0

Trợ lý tư vấn xe bằng AI (Google Gemini) cho web đại lý ô tô.

== Tính năng ==
* Nút "Trợ lý ảo" + khung chat đẹp trên máy tính và điện thoại, câu hỏi gợi ý, lời mời tự hiện.
* AI trả lời theo kho kiến thức riêng của từng web: dạy bằng chữ, ảnh, PDF, file TXT/CSV hoặc link trang web.
* Tự xin số điện thoại khi khách hỏi giá, trả góp, lái thử hoặc sau N tin nhắn.
* Nhận ra SĐT Việt Nam trong tin nhắn → gửi email kèm toàn bộ cuộc trò chuyện + Tracking Info (nguồn, trang đích, utm/gclid, IP, trình duyệt).
* Lưu hội thoại & lead trong WP Admin, lọc theo có/chưa có SĐT, nhãn nguồn (Google Ads, Facebook…).
* Bắn chuyển đổi: Google Ads (send_to), GA4 generate_lead, Meta Pixel Lead, GTM dataLayer "tnac_lead".
* Báo khách đang chat qua email / Zalo, chủ web vào trả lời trực tiếp, AI tự nhường.
* Chống spam: giới hạn tin nhắn theo phiên và theo IP. API key chỉ nằm trên máy chủ.
* Tự cập nhật từ GitHub (nhánh main).

== Cài cho web mới (10 phút) ==
1. Tải plugin: https://raw.githubusercontent.com/zznguyenanhtuanzz14i2-netizen/tna-ai-chat/dist/tna-ai-chat.zip
   → WP Admin → Plugin → Cài mới → Tải plugin lên → Kích hoạt.
2. AI Chat → Cài đặt:
   - Dán Gemini API key (aistudio.google.com/apikey). Model để mặc định gemini-flash-lite-latest.
   - Điền Tên đại lý, Hãng, Hotline, Zalo, Địa chỉ, Giờ làm việc.
   - Tên trợ lý + Lời chào theo tên đại lý.
   - Email nhận lead (nhiều email cách nhau dấu phẩy).
   - Web có thanh nút gọi/Zalo ở đáy điện thoại → "Cách đáy (điện thoại)" ≈ 120px; có nút lên đầu trang → "Cách đáy (máy tính)" ≈ 80px.
   - Nếu chạy Google Ads: dán send_to vào ô Google Ads conversion.
   → Lưu → bấm "Kiểm tra kết nối Gemini" (phải báo thành công).
3. Dạy AI → Trang web: dán link trang bảng giá + từng trang xe (mỗi lần 3–7 link) → Học từ web.
   Có bảng giá/khuyến mãi dạng ảnh, PDF → Học từ file. Kiểm tra lại ở "Kiến thức AI".
4. Kiểm tra email: web phải gửi được mail (WP Mail SMTP). Chat thử, để 1 SĐT test → xem cột Email = "Đã gửi" và thư về hộp thư.
5. Mở web trên điện thoại: nút Trợ lý ảo không đè nút khác, chat được.

== Cài đặt nhanh ==
1. Tải zip lên Plugin → Cài mới → Kích hoạt.
2. Menu "AI Chat" → Cài đặt: dán Gemini API key, điền thông tin đại lý, email nhận lead → Lưu → bấm "Kiểm tra kết nối Gemini".
3. "Dạy AI": tải bảng giá (ảnh/PDF), dán link trang xe, hoặc nhập chữ. Kiểm tra lại nội dung ở "Kiến thức AI".
4. Mở web, bấm "Trợ lý ảo" để chat thử.

Mở chat từ nút bất kỳ trên web: đặt link "#tro-ly-ai" hoặc thêm class "tnac-open-chat".

== Phát hành bản mới ==
Sửa "Version:" trong tna-ai-chat.php (và TNAC_VERSION), đẩy lên nhánh main. Các web sẽ thấy thông báo cập nhật trong vòng 6 giờ (hoặc bấm "Kiểm tra cập nhật ngay").

== Changelog ==

= 1.2.0 =
* Danh sách "Hội thoại & Lead" có cột Trạng thái: chấm xanh khi khách đang mở web, hoặc khách rời web bao lâu rồi (tự cập nhật, không cần tải lại trang).
* Email báo khi khách rời web, mỗi cuộc chat 1 email: khách đã hỏi gì, có để SĐT chưa, chủ web đã trả lời chưa. Bật sẵn, tắt ở Cài đặt → mục 5.

= 1.1.0 =
* Báo ngay qua email và Zalo (Zalo Bot) khi có khách bắt đầu chat, khi khách để lại SĐT và khi khách nhắn lúc bạn đang trả lời.
* Chủ web vào trả lời trực tiếp: bấm link trong thông báo (không cần đăng nhập, link có hạn 7 ngày), hoặc nhắn "#số nội dung" ngay trong Zalo.
* AI tự dừng khi chủ web trả lời, tự chạy tiếp khi chủ web trả lại hoặc để khách chờ quá số phút cài đặt.
* Lưu ý: "Gửi email khi có khách bắt đầu chat" bật sẵn, tắt ở Cài đặt → mục 5.

= 1.0.5 =
* Sửa lỗi không gõ được (bị "khóa") khi popup của theme bật lên giữa lúc chat; mở chat sẽ đóng popup đó.
* Sửa ô nhập bị theme ép cao 120px trên điện thoại.
* Bot tư vấn đầy đủ trước, chỉ lồng ghép xin số Zalo ở cuối khi phù hợp; không xin ở mọi câu, câu hỏi chung chung chỉ tư vấn.

= 1.0.4 =
* Bot thống nhất xin SỐ ZALO để tư vấn và gửi báo giá chi tiết; thêm ô "Câu xin Zalo" trong Cài đặt.
* Bot ghi nguyên văn tên phiên bản khi báo giá (không tự ghép tên).

= 1.0.3 =
* Sửa lỗi khung chat bị lệch (đầu khung nằm giữa, trống trên/dưới) trên theme có CSS cho thẻ section/header.
= 1.0.2 =
* Model mặc định gemini-flash-lite-latest (ổn định, ít quá tải).
* Thêm hướng dẫn cài cho web mới.

= 1.0.1 =
* Hỗ trợ Gemini 3 (mặc định gemini-3.8-flash, suy nghĩ mức thấp để trả lời nhanh).
* Model bị Google ngừng → tự chuyển sang gemini-flash-latest.
* Nới thời gian chờ.

= 1.0.0 =
* Bản đầu tiên.
