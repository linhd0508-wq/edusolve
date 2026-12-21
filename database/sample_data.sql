USE EduSolve;
GO

-- Chèn 10 cấp độ thăng cấp theo kế hoạch
INSERT INTO dbo.Levels (LevelNumber, Title, RequiredSolvedCount)
SELECT v.LevelNumber, v.Title, v.RequiredSolvedCount
FROM (VALUES
    (1, N'Tân binh', 0),
    (2, N'Người học hỏi', 5),
    (3, N'Người hỗ trợ', 10),
    (4, N'Người chia sẻ', 20),
    (5, N'Người giải đáp', 35),
    (6, N'Người giải đáp nâng cao', 50),
    (7, N'Chuyên gia', 75),
    (8, N'Bậc thầy kiến thức', 100),
    (9, N'Nhà thông thái', 150),
    (10, N'Huyền thoại tri thức', 200)
) AS v(LevelNumber, Title, RequiredSolvedCount)
WHERE NOT EXISTS (
    SELECT 1 FROM dbo.Levels AS l WHERE l.LevelNumber = v.LevelNumber
);
GO

-- Đồng bộ tên Level 1 theo đúng kế hoạch ("Tân binh")
UPDATE dbo.Levels
SET Title = N'Tân binh'
WHERE LevelNumber = 1;
GO

-- Chèn các môn học mẫu
INSERT INTO dbo.Subjects (SubjectName, Description)
SELECT v.SubjectName, v.Description
FROM (VALUES
    (N'Toán học', N'Đại số, giải tích, hình học và xác suất'),
    (N'Tin học', N'Lập trình, cấu trúc dữ liệu, mạng máy tính và CSDL'),
    (N'Tiếng Anh', N'Ngữ pháp, từ vựng, đọc hiểu và viết')
) AS v(SubjectName, Description)
WHERE NOT EXISTS (
    SELECT 1 FROM dbo.Subjects AS s WHERE s.SubjectName = v.SubjectName
);
GO

-- Chèn tài khoản mẫu (mật khẩu mẫu cần thay bằng password_hash() trong PHP khi chạy thật)
INSERT INTO dbo.Users (FullName, Email, PasswordHash, Role, SolvedCount, CurrentLevelId)
SELECT v.FullName, v.Email, v.PasswordHash, v.Role, v.SolvedCount, v.CurrentLevelId
FROM (VALUES
    (N'Quản trị viên EduSolve', 'admin@edusolve.local', 'hash_demo_admin', 'Admin', 0, 1),
    (N'Nguyễn Minh An', 'an.student@edusolve.local', 'hash_demo_student1', 'Student', 12, 3),
    (N'Trần Bảo Châu', 'chau.student@edusolve.local', 'hash_demo_student2', 'Student', 3, 1)
) AS v(FullName, Email, PasswordHash, Role, SolvedCount, CurrentLevelId)
WHERE NOT EXISTS (
    SELECT 1 FROM dbo.Users AS u WHERE u.Email = v.Email
);
GO

-- Chèn câu hỏi mẫu (chống trùng khi chạy lại)
DECLARE @AuthorId INT = (SELECT TOP 1 UserId FROM dbo.Users WHERE Email = 'chau.student@edusolve.local');
DECLARE @MathId INT = (SELECT TOP 1 SubjectId FROM dbo.Subjects WHERE SubjectName = N'Toán học');
DECLARE @ItId INT = (SELECT TOP 1 SubjectId FROM dbo.Subjects WHERE SubjectName = N'Tin học');

IF @AuthorId IS NOT NULL AND @MathId IS NOT NULL
   AND NOT EXISTS (SELECT 1 FROM dbo.Questions WHERE Title = N'Giải phương trình bậc hai')
BEGIN
    INSERT INTO dbo.Questions (UserId, SubjectId, Title, Content, Status)
    VALUES (@AuthorId, @MathId, N'Giải phương trình bậc hai', N'Cho phương trình x^2 - 5x + 6 = 0, hãy trình bày cách giải.', 'Open');
END;

IF @AuthorId IS NOT NULL AND @ItId IS NOT NULL
   AND NOT EXISTS (SELECT 1 FROM dbo.Questions WHERE Title = N'Cách sử dụng vòng lặp C++?')
BEGIN
    INSERT INTO dbo.Questions (UserId, SubjectId, Title, Content, Status)
    VALUES (@AuthorId, @ItId, N'Cách sử dụng vòng lặp C++?', N'Khi nào nên dùng for và khi nào nên dùng while trong C++?', 'Open');
END;
GO

-- Chèn lời giải mẫu (chống trùng khi chạy lại)
DECLARE @SolverId INT = (SELECT TOP 1 UserId FROM dbo.Users WHERE Email = 'an.student@edusolve.local');
DECLARE @Q1 INT = (SELECT TOP 1 QuestionId FROM dbo.Questions WHERE Title = N'Giải phương trình bậc hai');
DECLARE @Q2 INT = (SELECT TOP 1 QuestionId FROM dbo.Questions WHERE Title = N'Cách sử dụng vòng lặp C++?');

IF @SolverId IS NOT NULL AND @Q1 IS NOT NULL
   AND NOT EXISTS (SELECT 1 FROM dbo.Answers WHERE QuestionId = @Q1 AND UserId = @SolverId)
BEGIN
    INSERT INTO dbo.Answers (QuestionId, UserId, Content, IsAccepted, IsAIGenerated)
    VALUES (@Q1, @SolverId, N'Phân tích thành (x - 2)(x - 3) = 0 nên nghiệm là x = 2 hoặc x = 3.', 0, 0);
END;

IF @SolverId IS NOT NULL AND @Q2 IS NOT NULL
   AND NOT EXISTS (SELECT 1 FROM dbo.Answers WHERE QuestionId = @Q2 AND UserId = @SolverId)
BEGIN
    INSERT INTO dbo.Answers (QuestionId, UserId, Content, IsAccepted, IsAIGenerated)
    VALUES (@Q2, @SolverId, N'Dùng for khi biết trước số lần lặp, dùng while khi lặp theo điều kiện.', 0, 0);
END;
GO

-- Dọn lịch sử test giả của UserId = 1 để khớp trạng thái thực tế (0 bài, Level 1)
DELETE FROM dbo.LevelHistory
WHERE UserId = 1;

UPDATE dbo.Users
SET SolvedCount = 0,
    CurrentLevelId = (SELECT TOP 1 LevelId FROM dbo.Levels WHERE LevelNumber = 1)
WHERE UserId = 1;
GO

-- Chèn lịch sử thăng cấp mẫu cho Nguyễn Minh An (chống trùng khi chạy lại)
DECLARE @AnId INT = (SELECT TOP 1 UserId FROM dbo.Users WHERE Email = 'an.student@edusolve.local');
DECLARE @Lvl1 INT = (SELECT TOP 1 LevelId FROM dbo.Levels WHERE LevelNumber = 1);
DECLARE @Lvl2 INT = (SELECT TOP 1 LevelId FROM dbo.Levels WHERE LevelNumber = 2);
DECLARE @Lvl3 INT = (SELECT TOP 1 LevelId FROM dbo.Levels WHERE LevelNumber = 3);

IF @AnId IS NOT NULL AND @Lvl1 IS NOT NULL AND @Lvl2 IS NOT NULL AND @Lvl3 IS NOT NULL
   AND NOT EXISTS (SELECT 1 FROM dbo.LevelHistory WHERE UserId = @AnId)
BEGIN
    INSERT INTO dbo.LevelHistory (UserId, OldLevelId, NewLevelId, SolvedCountAtChange, Reason)
    VALUES
        (@AnId, @Lvl1, @Lvl2, 5, N'Đạt mốc 5 bài giải thành công'),
        (@AnId, @Lvl2, @Lvl3, 10, N'Đạt mốc 10 bài giải thành công');
END;
GO