<?php

namespace Modules\Project\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Project\Entities\Project;
use Modules\Project\Entities\ProjectStages;
use Modules\Project\Entities\ProjectTeamMember;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

class ProjectStageAccessTest extends TestCase
{
    use RefreshDatabase;

    private $project;

    protected function setUp(): void
    {
        parent::setUp();
        Permission::findOrCreate('projects.update');
        $this->project = Project::factory()->create();
    }

    public function test_people_outside_the_project_cannot_change_its_stages()
    {
        $this->signIn();

        $this->addStage($this->project)->assertForbidden();

        $this->assertSame(0, ProjectStages::count());
    }

    public function test_team_members_change_the_stages_of_their_project()
    {
        $this->signIn();
        ProjectTeamMember::factory()->create(['project_id' => $this->project->id, 'team_member_id' => auth()->id()]);

        $this->addStage($this->project)->assertOk();
        $this->addStage(Project::factory()->create())->assertForbidden();

        $this->assertSame([$this->project->id], ProjectStages::pluck('project_id')->all());
    }

    public function test_people_who_can_update_projects_change_the_stages()
    {
        $this->signInWithPermissions(['projects.update']);

        $this->addStage($this->project)->assertOk();
    }

    public function test_saving_stages_keeps_all_their_details()
    {
        $this->signInWithPermissions(['projects.update']);
        $stage = ProjectStages::create(['project_id' => $this->project->id, 'stage_name' => 'Design', 'status' => 'pending']);
        $details = [
            'comments' => 'Approved by the client',
            'status' => 'completed',
            'start_date' => '2027-01-04 10:00:00',
            'end_date' => '2027-01-05 10:00:00',
            'expected_end_date' => '2027-01-06',
        ];

        $this->manageStages([
            'project_id' => $this->project->id,
            'newStages' => [['stage_name' => 'Build'] + $details],
            'updatedStages' => [['id' => $stage->id, 'stage_name' => 'Design review'] + $details],
        ])->assertOk();

        $this->assertSame(['Design review', 'Build'], ProjectStages::orderBy('id')->pluck('stage_name')->all());
        foreach (ProjectStages::all() as $saved) {
            $this->assertSame('Approved by the client', $saved->comments);
            $this->assertSame('completed', $saved->status);
            $this->assertStringStartsWith('2027-01-04', (string) $saved->start_date);
            $this->assertStringStartsWith('2027-01-05', (string) $saved->end_date);
            $this->assertStringStartsWith('2027-01-06', (string) $saved->expected_end_date);
            $this->assertEquals(24 * 60 * 60, $saved->duration);
        }
    }

    public function test_a_stage_that_starts_and_ends_together_lasts_one_second()
    {
        $this->signInWithPermissions(['projects.update']);

        $this->manageStages([
            'project_id' => $this->project->id,
            'newStages' => [['stage_name' => 'Design', 'start_date' => '2027-01-04 10:00:00', 'end_date' => '2027-01-04 10:00:00', 'expected_end_date' => '2027-01-06']],
        ])->assertOk();

        $this->assertEquals(1, ProjectStages::first()->duration);
    }

    public function test_a_stage_of_another_project_stays_as_it_is()
    {
        $stage = ProjectStages::create(['project_id' => Project::factory()->create()->id, 'stage_name' => 'Design', 'status' => 'pending']);
        $this->signIn();
        ProjectTeamMember::factory()->create(['project_id' => $this->project->id, 'team_member_id' => auth()->id()]);

        $this->manageStages(['project_id' => $this->project->id, 'deletedStages' => [$stage->id]])->assertJsonValidationErrors('deletedStages.0');

        $this->assertNotNull($stage->fresh());
    }

    private function addStage(Project $project)
    {
        return $this->manageStages([
            'project_id' => $project->id,
            'newStages' => [['stage_name' => 'Design', 'start_date' => null, 'end_date' => null, 'expected_end_date' => '2027-02-01']],
        ]);
    }

    private function manageStages(array $data)
    {
        return $this->postJson('/projects/projects/manage-stage', $data);
    }
}
