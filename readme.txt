=== Tuấn Nguyễn AI Chat ===
Contributors: tuannguyenads
Requires at least: 6.0
Requires PHP: 7.4
Stable tag: 1.0.1

Trợ lý tư vấn xe bằng AI (Google Gemini) cho web đại lý ô tô.

== Tính năng ==
* Nút "Trợ lý ảo" + khung chat đẹp trên máy tính và điện thoại, câu hỏi gợi ý, lời mời tự hiện.
* AI trả lời theo kho kiến thức riêng của từng web: dạy bằng chữ, ảnh, PDF, file TXT/CSV hoặc link trang web.
* Tự xin số điện thoại khi khách hỏi giá, trả góp, lái thử hoặc sau N tin nhắn.
* Nhận ra SĐT Việt Nam trong tin nhắn → gửi email kèm toàn bộ cuộc trò chuyện + Tracking Info (nguồn, trang đích, utm/gclid, IP, trình duyệt).
* Lưu hội thoại & lead trong WP Admin, lọc theo có/chưa có SĐT, nhãn nguồn (Google Ads, Facebook…).
* Bắn chuyển đổi: Google Ads (send_to), GA4 generate_lead, Meta Pixel Lead, GTM dataLayer "tnac_lead".
* Chống spam: giới hạn tin nhắn theo phiên và theo IP. API key chỉ nằm trên máy chủ.
* Tự cập nhật từ GitHub (nhánh main).

== Cài đặt nhanh ==
1. Tải zip lên Plugin → Cài mới → Kích hoạt.
2. Menu "AI Chat" → Cài đặt: dán Gemini API key, điền thông tin đại lý, email nhận lead → Lưu → bấm "Kiểm tra kết nối Gemini".
3. "Dạy AI": tải bảng giá (ảnh/PDF), dán link trang xe, hoặc nhập chữ. Kiểm tra lại nội dung ở "Kiến thức AI".
4. Mở web, bấm "Trợ lý ảo" để chat thử.

Mở chat từ nút bất kỳ trên web: đặt link "#tro-ly-ai" hoặc thêm class "tnac-open-chat".

== Phát hành bản mới ==
Sửa "Version:" trong tna-ai-chat.php (và TNAC_VERSION), đẩy lên nhánh main. Các web sẽ thấy thông báo cập nhật trong vòng 6 giờ (hoặc bấm "Kiểm tra cập nhật ngay").

== Changelog ==
= 1.0.1 =
* Hỗ trợ Gemini 3 (mặc định gemini-3.8-flash, suy nghĩ mức thấp để trả lời nhanh).
* Model bị Google ngừng → tự chuyển sang gemini-flash-latest.
* Nới thời gian chờ.

= 1.0.0 =
* Bản đầu tiên.
