<?php

namespace Database\Seeders;

use App\Models\DeclarationLine;
use App\Models\Event;
use App\Models\Guardian;
use App\Models\Rating;
use App\Models\Registration;
use App\Models\Score;
use App\Models\Team;
use App\Models\User;
use App\Support\ContentSync;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Demo data matching the mockups: 54 teens (41 confirmed), adults, 4 county sites, 6 teams,
 * ratings, scores and wall lines. All names are invented samples.
 *
 * Safe to run on every deploy: users are upserted (password from DEMO_*_PASSWORD, skipped if empty
 * outside local/testing), and sample registrations are only added when there are none.
 * Set SEED_DEMO_DATA=false to stop adding sample registrations.
 */
class DemoSeeder extends Seeder
{
    private const FIRST_NAMES = ['Amani', 'Wanjiru', 'Otieno', 'Achieng', 'Kamau', 'Njeri', 'Baraka', 'Imani', 'Mwangi', 'Zawadi',
        'Kipchoge', 'Chebet', 'Omondi', 'Akinyi', 'Mutua', 'Wambui', 'Juma', 'Halima', 'Kiprono', 'Nafula', 'Odhiambo', 'Atieno',
        'Kariuki', 'Wairimu', 'Ochieng', 'Adhiambo', 'Njoroge', 'Muthoni', 'Kibet', 'Jeptoo', 'Ali', 'Fatuma', 'Wekesa', 'Nekesa',
        'Mugo', 'Nyokabi', 'Rotich', 'Cherono', 'Owino', 'Awino', 'Gitau', 'Wangari', 'Langat', 'Chelangat', 'Musyoka', 'Mwende',
        'Hassan', 'Aisha', 'Simiyu', 'Naliaka', 'Kimani', 'Wanjiku', 'Koech', 'Jerono'];

    public function run(): void
    {
        if (! Event::query()->exists()) {
            ContentSync::run();
        }
        $event = Event::current();

        $this->seedUsers();

        if (! filter_var(env('SEED_DEMO_DATA', true), FILTER_VALIDATE_BOOL) || $event->registrations()->exists()) {
            return;
        }

        mt_srand(2026);
        DB::transaction(fn () => $this->seedEvent($event));
    }

    private function seedUsers(): void
    {
        $local = app()->environment('local', 'testing');
        $users = [
            ['role' => 'organiser', 'name' => 'Demo Organiser', 'email' => 'organiser@genalpha.okjtech.co.ke'],
            ['role' => 'safeguarding_lead', 'name' => 'Demo Safeguarding Lead', 'email' => 'safeguarding@genalpha.okjtech.co.ke'],
            ['role' => 'judge', 'name' => 'Demo Judge', 'email' => 'judge@genalpha.okjtech.co.ke'],
            ['role' => 'mentor', 'name' => 'Demo Mentor', 'email' => 'mentor@genalpha.okjtech.co.ke'],
        ];
        foreach ($users as $u) {
            $password = config('genalpha.demo_passwords.'.$u['role']) ?: ($local ? 'password' : null);
            if (! $password) {
                continue;
            }
            $user = User::query()->firstOrNew(['email' => $u['email']]);
            $user->fill(['name' => $u['name'], 'role' => $u['role'], 'password' => $password])->save();
        }
    }

    private function seedEvent(Event $event): void
    {
        $counties = ['Nairobi', 'Nairobi', 'Nairobi', 'Nairobi', 'Kisumu', 'Mombasa', 'Nakuru', 'Other county'];
        $teens = collect();
        foreach (range(1, 54) as $i) {
            $county = $counties[mt_rand(0, count($counties) - 1)];
            $confirmed = $i <= 41;
            $r = Registration::create([
                'event_id' => $event->id,
                'role' => 'teen',
                'status' => $confirmed ? 'confirmed' : 'pending_consent',
                'code' => sprintf('T-%04d', $i),
                'first_name' => self::FIRST_NAMES[$i - 1],
                'age' => mt_rand(13, 17),
                'county' => $county,
                'joining_mode' => $county === 'Nairobi' ? 'in_person' : 'county_site',
                'kca_rep' => $i % 11 === 0,
                'access_needs' => $i === 7 ? 'Sample: sits near the front to hear' : null,
            ]);
            if ($confirmed) {
                $r->issuePass();
                $r->save();
            }
            Guardian::create([
                'registration_id' => $r->id,
                'name' => 'Sample Parent '.$i,
                'phone' => sprintf('+2547000%05d', $i),
                'consent_status' => $confirmed ? 'given' : 'pending',
                'consent_at' => $confirmed ? now()->subDays(mt_rand(1, 6)) : null,
                'photo_preference' => $confirmed ? ['no_photos', 'group_only', 'ok', 'group_only'][$i % 4] : null,
                'day0_booked' => $confirmed && $i % 5 !== 0,
            ]);
            if ($confirmed) {
                $teens->push($r);
            }
        }

        $adults = collect();
        $n = ['mentor' => 0, 'child_officer_lawyer' => 0, 'judge' => 0];
        $plan = [['mentor', 14, 12], ['child_officer_lawyer', 12, 11], ['judge', 4, 4]];
        foreach ($plan as [$role, $count, $cleared]) {
            foreach (range(1, $count) as $i) {
                $n[$role]++;
                $r = Registration::create([
                    'event_id' => $event->id,
                    'role' => $role,
                    'status' => 'confirmed',
                    'code' => sprintf('%s-%04d', Registration::PREFIX[$role], $n[$role]),
                    'full_name' => 'Sample '.Str::headline(str_replace('_', ' ', $role)).' '.$i,
                    'organisation' => ['Moringa School', 'Lawyers Hub', 'State Department for Children Services', 'Volunteer'][$i % 4],
                    'email' => "sample.{$role}.{$i}@example.org",
                    'phone' => sprintf('+2547110%05d', $i + ($role === 'mentor' ? 0 : ($role === 'judge' ? 200 : 100))),
                    'briefing_ack' => true,
                    'conduct_ack' => true,
                    'cleared' => $i <= $cleared,
                ]);
                $r->issuePass();
                $r->save();
                if ($role !== 'judge' && $i <= $cleared) {
                    $adults->push($r);
                }
            }
        }

        // Six teams, as if the draw had run.
        $teams = collect(range(1, 6))->map(fn ($num) => Team::create([
            'event_id' => $event->id, 'number' => $num, 'stream' => $num % 2 ? 'protect' : 'participate',
        ]));
        foreach ($teens->values() as $i => $t) {
            $t->update(['team_id' => $teams[$i % 6]->id]);
        }
        foreach ($adults->values() as $i => $a) {
            if ($i < 24) {
                $a->update(['team_id' => $teams[$i % 6]->id]);
            }
        }

        // Clause ratings, roughly as on the wall mockup.
        $pattern = [
            'c10' => ['green', 'green', 'amber', 'green', 'red', 'green'],
            'c12' => ['red', 'amber', 'red', 'red', 'amber', 'green'],
            'c13_16' => ['amber', 'green', 'amber', 'red', 'green', 'amber'],
            'c18' => ['green', 'amber', 'green', 'amber', 'green', 'red'],
        ];
        $reasons = [
            'green' => 'Sample: this protects us and is easy to understand.',
            'amber' => 'Sample: good idea, but it needs to say who checks.',
            'red' => 'Sample: this would lock 13-year-olds out of things they need.',
        ];
        foreach ($teams as $idx => $team) {
            foreach ($pattern as $clause => $colours) {
                Rating::create(['team_id' => $team->id, 'clause' => $clause, 'colour' => $colours[$idx], 'reason' => $reasons[$colours[$idx]]]);
            }
        }

        $lines = [
            [2, '[Sample] We ask that AI explains why it shows us what it shows us.', true],
            [6, '[Sample] We ask to be asked before our school picks an AI tool for us.', true],
            [4, '[Sample] We ask that reporting a problem is as easy as sending a message.', true],
            [1, '[Sample] We ask that age checks protect us without taking our privacy.', true],
            [3, '[Sample] We ask for a say in the rules before they are final.', false],
            [5, '[Sample] We ask that apps tell us in plain words what they do with our data.', false],
        ];
        foreach ($lines as [$num, $text, $approved]) {
            DeclarationLine::create([
                'team_id' => $teams[$num - 1]->id, 'text' => $text, 'approved' => $approved, 'approved_at' => $approved ? now() : null,
            ]);
        }

        // Scores from the demo judge (teams 1 to 3) and two sample judges (all teams).
        $criteria = $event->setting('criteria');
        $judges = collect([User::query()->where('role', 'judge')->first()])->filter();
        foreach ([1, 2] as $j) {
            $judges->push(User::query()->firstOrCreate(
                ['email' => "sample.judge{$j}@example.org"],
                ['name' => "Sample Judge {$j}", 'role' => 'judge', 'password' => Str::random(40)],
            ));
        }
        foreach ($judges as $ji => $judge) {
            foreach ($teams as $ti => $team) {
                if ($ji === 0 && $judge->email === 'judge@genalpha.okjtech.co.ke' && $ti >= 3) {
                    continue;
                }
                $s = [];
                foreach (array_keys($criteria) as $ci => $k) {
                    $s[$k] = max(1, min(5, 3 + (($ti + $ci + $ji) % 3) - ($ti === 5 ? 1 : 0)));
                }
                Score::create([
                    'team_id' => $team->id, 'user_id' => $judge->id, 'criteria' => $s,
                    'total' => Score::weightedTotal($s, $criteria),
                    'comment' => 'Sample: clear pitch, keep the examples from your own lives.',
                ]);
            }
        }
    }
}
