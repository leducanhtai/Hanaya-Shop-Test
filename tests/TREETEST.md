✅ PHẢI CÓ:
├── Unit Tests (40-50% coverage)
│ ├── Controllers (test methods riêng lẻ) ← Functional ✅
│ ├── Models (test relationships, scopes) ← Functional ✅
│ ├── Services (test business logic) ← Functional + Data Flow ✅
│ ├── Middleware (security, authorization) ← THÊM MỚI 🔴
│ └── Requests (validation rules) ← THÊM MỚI 🔴
│
├── Integration Tests (30-40% coverage)
│ ├── Feature Tests (HTTP requests + DB) ← Functional ✅
│ │ ├── Controllers
│ │ ├── Middleware (HTTP flow) ← THÊM MỚI 🟡
│ │ └── Requests (form submission) ← THÊM MỚI 🟡
│ └── Database Tests (factories, seeders) ← Functional ✅
│
├── Techniques:
│ ├── C0/C1 Coverage (mặc định PHPUnit cung cấp) ← Control Flow ✅
│ ├── Boundary Value Analysis (test 0, -1, min, max) ← Functional ✅
│ └── Equivalence Partitioning (nhóm input tương tự) ← Functional ⚠️
│
└── Regression Testing (chạy tự động mọi tests) ← Functional ✅

⚠️ NÊN CÓ (nếu có thời gian):
├── C2 Condition Coverage ← Control Flow ✅ BẠN ĐANG LÀM
├── Security Tests (authentication, authorization) ← Functional ⚠️
│ ├── Middleware tests (CheckRole, IsAdmin) ← THÊM MỚI 🔴
│ └── Request throttling tests ← THÊM MỚI 🟡
├── Edge Case Tests (null, empty, invalid data) ← Functional ⚠️
├── Notifications (OPTIONAL) ← Functional 🟢
│ ├── Unit/Notifications/ ← Tùy chọn
│ │ └── OrderNotificationsTest.php ← Test 1-2 critical
│ └── Feature/Notifications/ ← Integration
│ └── NotificationDeliveryTest.php ← Test gửi thực tế
└── Data Flow Testing ← Data Flow ✅ ĐÃ CÓ folder tests/Data-flow/
