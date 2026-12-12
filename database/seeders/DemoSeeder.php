<?php

namespace Database\Seeders;

use App\Models\BonusEntry;
use App\Models\CardVote;
use App\Models\DeckAnswer;
use App\Models\DeclarationLine;
use App\Models\Event;
use App\Models\Guardian;
use App\Models\IdeaCard;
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

        if (! config('genalpha.seed_demo_data')) {
            return;
        }
        if (! $event->registrations()->exists()) {
            mt_srand(2026);
            DB::transaction(fn () => $this->seedEvent($event));
        }
        // Added with roadmap v2, so it also fills in databases seeded before (idempotent).
        DB::transaction(fn () => $this->seedWorkspaces($event));
        DB::transaction(fn () => $this->seedDecks($event));
        DB::transaction(fn () => $this->seedBonuses($event));
    }

    /** A few ticked bonus answers, so fun points show on the wall in the demo. */
    private function seedBonuses(Event $event): void
    {
        $teams = $event->teams()->orderBy('number')->take(3)->get();
        if ($teams->isEmpty() || BonusEntry::query()->whereIn('team_id', $teams->pluck('id'))->exists()) {
            return;
        }
        $samples = [
            ['team' => '[Sample] Your age, not your ID', 'rule' => '[Sample] The app has to ask, not guess.'],
            ['team' => '[Sample] Ask us first!', 'rule' => '[Sample] Grown-ups choose; we should too.', 'problem' => '[Sample] The student with no phone.'],
            ['team' => '[Sample] Rules for us, by us'],
        ];
        $points = config('workspace.bonus_points.step');
        foreach ($teams as $i => $team) {
            foreach ($samples[$i] as $step => $text) {
                BonusEntry::create(['team_id' => $team->id, 'step' => $step, 'text' => $text, 'points' => $points, 'ticked_at' => now()]);
            }
        }
    }

    /** Sample pitch decks: two complete, one half done, the rest empty. */
    private function seedDecks(Event $event): void
    {
        $teams = $event->teams()->orderBy('number')->get();
        if ($teams->isEmpty() || DeckAnswer::query()->whereIn('team_id', $teams->pluck('id'))->exists()) {
            return;
        }
        // Two complete sample decks for the one challenge (owner's request, 12 Dec).
        $samples = [[
            'team' => ['name' => 'The Rule Rewriters', '_icon' => 'shield-check'],
            'problem' => ['harm' => 'Fake pictures and AI tricks', 'story' => '[Sample] A student\'s photo from the class group is edited into a fake and spreads overnight. She is too scared to tell anyone.', '_icon' => 'alert-triangle'],
            'rule' => ['who' => 'Apps and tech companies', 'rule' => '[Sample] Apps must let a child report a fake picture of them in two taps, and take it down within one day.'],
            'build' => [
                'app' => ['name' => 'PicGuard', 'feature' => '[Sample] Fake Photo Alarm', 'type' => 'A social app', 'theme' => 'berry', 'logo' => 'shield-check'],
                'screen1' => ['title' => 'Your feed', 'blocks' => [
                    ['type' => 'alert', 'text' => '[Sample] A picture of you was posted. It may be edited.'],
                    ['type' => 'picture', 'icon' => 'search', 'text' => 'We checked it: 9 in 10 chance it is fake.'],
                    ['type' => 'button', 'text' => 'What can I do?', 'to' => 2],
                ]],
                'screen2' => ['title' => 'Fake Photo Alarm', 'blocks' => [
                    ['type' => 'heading', 'text' => 'Take it down?'],
                    ['type' => 'checklist', 'items' => ['Hide it from everyone now', 'Send it to a real person to check', 'Tell my trusted adult']],
                    ['type' => 'button', 'text' => 'Take it down', 'to' => 3],
                    ['type' => 'button', 'text' => 'Not now', 'style' => 'plain', 'to' => 1],
                ]],
                'screen3' => ['title' => 'Done', 'blocks' => [
                    ['type' => 'picture', 'icon' => 'check-circle', 'text' => 'Hidden. A real person checks it within a day.'],
                    ['type' => 'toggle', 'text' => 'Tell me what they decide', 'on' => true],
                ]],
            ],
            'voice' => ['step1' => '[Sample] Class reps collect views in every class.', 'step2' => '[Sample] Students test the alarm for a month.', 'step3' => '[Sample] A children\'s panel checks it every year.'],
            'impact' => ['impact' => '[Sample] Fakes come down before they spread.', 'risk' => '[Sample] People report real photos to bully someone.', 'fix' => '[Sample] A trained person checks each report.'],
            'line' => ['line' => '[Sample] We ask that fake pictures of us come down within a day.'],
        ], [
            'team' => ['name' => 'Voices Online', '_icon' => 'megaphone'],
            'problem' => ['harm' => 'Strangers who want to meet or chat', 'story' => '[Sample] A younger brother gets friendly messages in a game from someone who says they are 12.'],
            'rule' => ['who' => 'Apps and tech companies', 'rule' => '[Sample] Games must warn children before a private chat with someone who is not their friend.', '_icon' => 'message-circle'],
            'build' => [
                'app' => ['name' => 'Kijiji Play', 'feature' => '[Sample] Stranger Check', 'type' => 'A game', 'theme' => 'forest', 'logo' => 'users'],
                'screen1' => ['title' => 'Game chat', 'blocks' => [
                    ['type' => 'message', 'from' => 'Player 7781', 'text' => '[Sample] You are good at this! Chat with me in private?'],
                    ['type' => 'button', 'text' => 'Open chat', 'to' => 2],
                ]],
                'screen2' => ['title' => 'Stranger Check', 'blocks' => [
                    ['type' => 'alert', 'text' => '[Sample] You do not know this player. Their age is not checked.'],
                    ['type' => 'choice', 'text' => 'What do you want to do?', 'options' => ['Block them', 'Ask a trusted adult', 'Chat anyway']],
                    ['type' => 'timer', 'text' => 'Think first', 'minutes' => 1],
                ]],
            ],
            'voice' => ['step1' => '[Sample] Children vote on the warning words.', 'step2' => '[Sample] Younger children test it first.', 'step3' => '[Sample] Reports go to a children\'s panel.'],
            'impact' => ['impact' => '[Sample] Fewer private chats with strangers.', 'risk' => '[Sample] Children ignore the warning.', 'fix' => '[Sample] Children write the warning themselves.'],
            'line' => ['line' => '[Sample] We ask that games check who is talking to us.'],
        ]];
        foreach ($teams as $ti => $team) {
            $sample = $samples[$ti % 2];
            if ($ti >= 3) {
                break;
            }
            if ($ti === 2) {
                $sample = array_slice($sample, 0, 3, true); // half done
            }
            foreach ($sample as $step => $fields) {
                foreach ($fields as $field => $value) {
                    if (is_array($value)) {
                        $value = json_encode($value, JSON_UNESCAPED_UNICODE); // prototype answers are JSON
                    }
                    if ($value !== null) {
                        DeckAnswer::create(['team_id' => $team->id, 'step' => $step, 'field' => $field, 'value' => $value]);
                    }
                }
            }
        }
    }

    /** Sample idea cards and dot votes, so the team workspace and its mirrors look alive in the demo. */
    private function seedWorkspaces(Event $event): void
    {
        $teams = $event->teams()->orderBy('number')->get();
        if ($teams->isEmpty() || IdeaCard::query()->whereIn('team_id', $teams->pluck('id'))->exists()) {
            return;
        }
        $ideas = [
            '[Sample] Ask us before the rule starts, not after.',
            '[Sample] A report button that works without data bundles.',
            '[Sample] Age checks that do not keep a copy of our ID.',
            '[Sample] Explain the rule in Kiswahili and Sheng too.',
            '[Sample] Fines should pay for digital safety lessons in schools.',
            '[Sample] Students without phones need a way to be heard.',
        ];
        foreach ($teams as $ti => $team) {
            $teens = $team->teens()->orderBy('code')->get();
            foreach (array_slice($ideas, 0, 3 + $ti % 3) as $i => $text) {
                $card = IdeaCard::create(['team_id' => $team->id, 'registration_id' => $teens[$i]->id ?? null, 'text' => $text]);
                foreach ($teens->take(($i * 2 + $ti) % 5) as $voter) {
                    if (CardVote::query()->where('voter', 'r:'.$voter->id)->count() >= 3) {
                        continue;
                    }
                    CardVote::create(['idea_card_id' => $card->id, 'team_id' => $team->id, 'voter' => 'r:'.$voter->id]);
                }
            }
        }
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
            $user->fill(['name' => $u['name'], 'role' => $u['role'], 'password' => $password]);
            // Demo addresses are not real inboxes, so they count as checked; real staff confirm theirs.
            $user->email_verified_at ??= now();
            $user->save();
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
                'email' => sprintf('sample.parent.%d@example.org', $i),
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
            'event_id' => $event->id, 'number' => $num, 'stream' => $event->setting('challenge', 'shape'),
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
                    // Judges stay within a point of each other, except one criterion on team 4, so Results
                    // shows a single "far apart" flag in the demo.
                    $s[$k] = max(1, min(5, 2 + (($ti + $ci) % 2) + ($ji % 2) + ($ci < (5 - $ti) % 4 ? 1 : 0) - ($ti === 5 ? 1 : 0) - ($ti === 3 && $ci === 1 && $ji === 2 ? 2 : 0)));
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
