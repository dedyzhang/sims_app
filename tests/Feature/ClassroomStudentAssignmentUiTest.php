<?php

namespace Tests\Feature;

use App\Models\Classroom;
use App\Models\ClassroomAssignment;
use App\Models\ClassroomMember;
use App\Models\ClassroomSubmission;
use App\Models\Kelas;
use App\Models\Pelajaran;
use App\Models\Semester;
use App\Models\Siswa;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ClassroomStudentAssignmentUiTest extends TestCase
{
    use RefreshDatabase;

    public static function scoreVisibility(): array
    {
        return [
            'hidden positive' => [true, 87],
            'hidden zero' => [true, 0],
            'visible positive' => [false, 87],
            'visible zero' => [false, 0],
        ];
    }

    #[DataProvider('scoreVisibility')]
    public function test_graded_score_respects_visibility_in_list_and_detail(bool $hidden, int $score): void
    {
        [$student, $room, $assignment] = $this->assignmentForStudent('graded', $hidden, $score);
        $this->actingAs($student);

        $list = $this->get(route('classroom.show', ['classroom' => $room, 'tab' => 'tugas']))->assertOk();
        $detail = $this->get(route('classroom.assignment.show', [$assignment, 'class' => $room->uuid]))->assertOk();

        if ($hidden) {
            foreach ([$list, $detail] as $response) {
                $response->assertSeeText('Tugas sudah dikoreksi');
                $this->assertDoesNotMatchRegularExpression('/Nilai:?\s+' . $score . '\b/u', $response->getContent());
            }
        } else {
            $list->assertSeeText('Nilai ' . $score)->assertDontSee('@elseNilai');
            $detail->assertSeeText('Nilai: ' . $score . ' / 100');
        }
    }

    public static function submissionStates(): array
    {
        return [
            'draft' => ['draft', 'Draf Jawaban'],
            'returned' => ['returned', 'Jawaban Dikembalikan'],
            'submitted' => ['submitted', 'Sudah dikumpulkan'],
        ];
    }

    #[DataProvider('submissionStates')]
    public function test_list_uses_same_submission_status_as_detail(string $state, string $label): void
    {
        [$student, $room, $assignment] = $this->assignmentForStudent($state);
        $this->actingAs($student);

        $list = $this->get(route('classroom.show', ['classroom' => $room, 'tab' => 'tugas']))->assertOk()->assertSeeText($label);
        $this->get(route('classroom.assignment.show', [$assignment, 'class' => $room->uuid]))->assertOk()->assertSeeText($label);

        if ($state !== 'submitted') {
            $list->assertDontSeeText('Sudah dikumpulkan');
        }
    }

    public function test_assignment_breadcrumb_and_back_link_return_to_the_assignments_tab(): void
    {
        [$student, $room, $assignment] = $this->assignmentForStudent();
        $expected = route('classroom.show', ['classroom' => $room, 'tab' => 'tugas']);
        $this->actingAs($student);

        $detail = $this->get(route('classroom.assignment.show', [$assignment, 'class' => $room->uuid]));
        $detail->assertOk();
        $this->assertSame(2, substr_count($detail->getContent(), 'href="' . e($expected) . '"'));
        $this->get($expected)->assertOk()->assertSee("tab: 'tugas'", false)->assertSeeText('Belum dikumpulkan');
    }

    private function assignmentForStudent(?string $state = null, bool $hidden = false, ?int $score = null): array
    {
        $teacher = User::create(['username' => 'guru_tugas_ui', 'password' => Hash::make('password'), 'access' => 'guru']);
        $student = User::create(['username' => 'siswa_tugas_ui', 'password' => Hash::make('password'), 'access' => 'siswa']);
        $kelas = Kelas::create(['tingkat' => 7, 'kelas' => 'D']);
        Siswa::create(['id_login' => $student->uuid, 'id_kelas' => $kelas->uuid, 'nama' => 'Siswa Tugas', 'nis' => '7119', 'jk' => 'L', 'face_descriptor' => [0.1, 0.2]]);
        $pelajaran = Pelajaran::create(['nama' => 'Bahasa Indonesia', 'kkm' => 75]);
        $semester = Semester::create(['semester' => 1, 'tahun' => '2026/2027', 'aktif' => true]);
        $room = Classroom::create([
            'id_semester' => $semester->id, 'id_kelas' => $kelas->uuid, 'id_pelajaran' => $pelajaran->uuid,
            'title' => 'Ruang Bahasa Indonesia', 'status' => 'published', 'class_code' => 'TUGASUI', 'created_by' => $teacher->uuid,
        ]);
        ClassroomMember::create(['classroom_id' => $room->uuid, 'user_id' => $student->uuid, 'role_in_class' => 'siswa', 'joined_at' => now()]);
        $assignment = ClassroomAssignment::create([
            'classroom_id' => $room->uuid, 'created_by' => $teacher->uuid, 'title' => 'Latihan Menulis',
            'status' => 'published', 'max_score' => 100, 'hide_scores' => $hidden,
        ]);
        $assignment->classrooms()->attach($room->uuid);
        if ($state !== null) {
            ClassroomSubmission::create([
                'assignment_id' => $assignment->uuid, 'classroom_id' => $room->uuid, 'student_id' => $student->uuid,
                'status' => $state, 'score' => $score, 'submitted_at' => $state === 'draft' ? null : now(),
            ]);
        }

        return [$student, $room, $assignment];
    }
}
