<?php

namespace BuybackManager\Tests\Unit;

use BuybackManager\Integrations\ManagerCoreIntegration;
use BuybackManager\Services\Ecosystem\PluginStatus;
use BuybackManager\Tests\Sqlite;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\TestCase;

class PluginStatusTest extends TestCase
{
    private const NONE = [
        'manager-core' => false,
        'hr-manager' => false,
        'seat-broadcast' => false,
        'seat-connector' => false,
        'warlof-discord' => false,
    ];

    private static function labels(array $badges): array
    {
        return array_map(fn (array $b) => $b['label'] . '/' . $b['tone'] . ($b['pulse'] ? '/pulse' : ''), $badges);
    }

    public function test_the_manager_core_box_follows_manager_core(): void
    {
        $without = PluginStatus::resolve(self::NONE);
        $this->assertSame(['state' => 'red', 'banner' => 'Not installed', 'coming_soon' => false, 'installed' => false], $without['hub']);
        // Buyback Manager works without it, so it is never pressed as Recommended.
        $this->assertSame(['Not installed/warning'], self::labels($without['plugins']['manager-core']['badges']));

        $with = PluginStatus::resolve(['manager-core' => true] + self::NONE);
        $this->assertSame(['state' => 'on', 'banner' => null, 'coming_soon' => false, 'installed' => true], $with['hub']);
        $this->assertSame(['Installed/success'], self::labels($with['plugins']['manager-core']['badges']));
    }

    public function test_pricing_through_manager_core_is_yellow_without_it(): void
    {
        $without = PluginStatus::resolve(self::NONE)['features']['mc-pricing'];
        $this->assertSame(['yellow', 'Plugin not installed', 'Manager Core'], [$without['state'], $without['banner'], $without['needs']]);

        $with = PluginStatus::resolve(['manager-core' => true] + self::NONE)['features']['mc-pricing'];
        $this->assertSame(['on', null, 'Manager Core'], [$with['state'], $with['banner'], $with['using']]);
    }

    public function test_hr_credit_needs_manager_core_first_then_hr_manager(): void
    {
        $none = PluginStatus::resolve(self::NONE);
        $this->assertSame('red', $none['features']['hr-credit']['state']);
        $this->assertSame('Manager Core and HR Manager', $none['features']['hr-credit']['needs']);
        $this->assertSame(['Not installed/warning'], self::labels($none['plugins']['hr-manager']['badges']));

        $hrOnly = PluginStatus::resolve(['hr-manager' => true] + self::NONE);
        $this->assertSame('red', $hrOnly['features']['hr-credit']['state']);
        $this->assertSame('Manager Core', $hrOnly['features']['hr-credit']['needs']);
        $this->assertSame(['Installed/success', 'Needs Manager Core/danger'], self::labels($hrOnly['plugins']['hr-manager']['badges']));

        $mcOnly = PluginStatus::resolve(['manager-core' => true] + self::NONE);
        $this->assertSame('yellow', $mcOnly['features']['hr-credit']['state']);
        $this->assertSame('HR Manager', $mcOnly['features']['hr-credit']['needs']);

        $both = PluginStatus::resolve(['manager-core' => true, 'hr-manager' => true] + self::NONE);
        $this->assertSame('on', $both['features']['hr-credit']['state']);
        $this->assertSame('Manager Core and HR Manager', $both['features']['hr-credit']['using']);
        $this->assertSame(['Installed/success'], self::labels($both['plugins']['hr-manager']['badges']));
    }

    public function test_role_names_need_one_discord_plugin_and_say_which(): void
    {
        $none = PluginStatus::resolve(self::NONE);
        $this->assertSame('yellow', $none['features']['role-names']['state']);
        $this->assertSame('SeAT Broadcast or SeAT Connector', $none['features']['role-names']['needs']);
        $this->assertSame(['Not installed/warning'], self::labels($none['plugins']['seat-broadcast']['badges']));

        foreach (['seat-broadcast' => 'SeAT Broadcast', 'seat-connector' => 'SeAT Connector', 'warlof-discord' => 'Warlof Discord'] as $key => $name) {
            $status = PluginStatus::resolve([$key => true] + self::NONE);
            $this->assertSame('on', $status['features']['role-names']['state'], $key);
            $this->assertSame($name, $status['features']['role-names']['using'], $key);
        }
    }

    public function test_a_missing_discord_plugin_whose_job_another_already_does_is_grey(): void
    {
        $connector = PluginStatus::resolve(['seat-connector' => true] + self::NONE);
        $this->assertSame(['Not installed/secondary'], self::labels($connector['plugins']['seat-broadcast']['badges']));
        $this->assertSame(['Installed/success'], self::labels($connector['plugins']['seat-connector']['badges']));

        // The others list roles too, but only SeAT Connector knows whose
        // Discord account is whose.
        foreach (['seat-broadcast', 'warlof-discord'] as $key) {
            $status = PluginStatus::resolve([$key => true] + self::NONE);
            $this->assertSame(['Not installed/warning'], self::labels($status['plugins']['seat-connector']['badges']), $key);
        }
    }

    public function test_seller_pings_and_the_member_picker_follow_seat_connector_alone(): void
    {
        foreach (['seller-pings', 'member-names'] as $feature) {
            $broadcastOnly = PluginStatus::resolve(['seat-broadcast' => true] + self::NONE)['features'][$feature];
            $this->assertSame(['yellow', 'Plugin not installed', 'SeAT Connector'], [$broadcastOnly['state'], $broadcastOnly['banner'], $broadcastOnly['needs']], $feature);

            $connector = PluginStatus::resolve(['seat-connector' => true] + self::NONE)['features'][$feature];
            $this->assertSame(['on', 'SeAT Connector'], [$connector['state'], $connector['using']], $feature);
        }
    }

    public function test_seller_messages_need_seat_connector_and_its_bot(): void
    {
        $none = PluginStatus::resolve(self::NONE)['features']['seller-dms'];
        $this->assertSame(['yellow', 'SeAT Connector and Discord bot'], [$none['state'], $none['needs']]);

        $noBot = PluginStatus::resolve(['seat-connector' => true] + self::NONE)['features']['seller-dms'];
        $this->assertSame(['yellow', 'Discord bot', 'SeAT Connector'], [$noBot['state'], $noBot['needs'], $noBot['using']]);

        $both = PluginStatus::resolve(['seat-connector' => true, 'discord-bot' => true] + self::NONE)['features']['seller-dms'];
        $this->assertSame(['on', 'SeAT Connector and Discord bot'], [$both['state'], $both['using']]);
    }

    public function test_settings_badges_name_each_plugin_a_feature_needs_and_whether_it_is_here(): void
    {
        $none = PluginStatus::featureBadges(self::NONE);
        $this->assertSame(['Manager Core: not detected/warning'], self::labels($none['mc-pricing']['badges']));
        $this->assertSame(['Manager Core: not detected/danger', 'HR Manager: not detected/warning'], self::labels($none['hr-credit']['badges']));
        $this->assertSame(['SeAT Broadcast or SeAT Connector: not detected/warning'], self::labels($none['role-names']['badges']));
        $this->assertSame('None of these is installed on this server. Any one of them is enough.', $none['role-names']['badges'][0]['title']);
        $this->assertSame(['SeAT Connector: not detected/warning', 'Discord bot: not set up/warning'], self::labels($none['seller-dms']['badges']));
        $this->assertStringContainsString('no Discord bot set up', $none['seller-dms']['badges'][1]['title']);
        $this->assertSame('red', $none['hr-credit']['state']);

        $connector = PluginStatus::featureBadges(['seat-connector' => true] + self::NONE);
        $this->assertSame(['SeAT Connector: detected/success'], self::labels($connector['role-names']['badges']));
        $this->assertSame(['SeAT Connector: detected/success'], self::labels($connector['seller-pings']['badges']));
        $this->assertSame('on', $connector['seller-pings']['state']);
        $this->assertSame(['SeAT Connector: detected/success', 'Discord bot: not set up/warning'], self::labels($connector['seller-dms']['badges']));
        $this->assertSame('yellow', $connector['seller-dms']['state']);

        $all = PluginStatus::featureBadges(['seat-connector' => true, 'discord-bot' => true, 'seat-broadcast' => true, 'warlof-discord' => true] + self::NONE);
        $this->assertSame(
            ['SeAT Broadcast: detected/success', 'SeAT Connector: detected/success', 'Warlof Discord: detected/success'],
            self::labels($all['role-names']['badges']),
            'every source found is named'
        );
        $this->assertSame(['SeAT Connector: detected/success', 'Discord bot: set up/success'], self::labels($all['seller-dms']['badges']));
        $this->assertSame('on', $all['seller-dms']['state']);
    }

    public function test_a_manager_core_too_old_to_use_says_so_on_its_settings_badge(): void
    {
        $note = 'Manager Core 1.1.0 is installed, but Buyback Manager needs 1.2.0 or later, so it works without it until Manager Core is updated.';
        $old = PluginStatus::featureBadges(self::NONE, $note);

        $this->assertSame(['Manager Core: too old/warning'], self::labels($old['mc-pricing']['badges']));
        $this->assertSame($note, $old['mc-pricing']['badges'][0]['title']);
        $this->assertSame(['Manager Core: too old/danger', 'HR Manager: not detected/warning'], self::labels($old['hr-credit']['badges']));
        $this->assertSame(['SeAT Broadcast or SeAT Connector: not detected/warning'], self::labels($old['role-names']['badges']), 'only Manager Core is too old');
    }

    public function test_a_settings_badge_for_a_connection_not_built_yet_says_coming_soon(): void
    {
        $plugins = ['seat-connector' => ['ready' => false] + PluginStatus::PLUGINS['seat-connector']] + PluginStatus::PLUGINS;
        $badges = PluginStatus::featureBadges(['seat-connector' => true] + self::NONE, null, $plugins);

        $this->assertSame(['SeAT Connector: coming soon/secondary'], self::labels($badges['seller-pings']['badges']));
        $this->assertSame(['SeAT Broadcast: not detected/warning'], self::labels($badges['role-names']['badges']), 'the sources that are ready are still named');
    }

    public function test_warlof_is_found_but_not_listed(): void
    {
        $this->assertSame(
            ['manager-core', 'hr-manager', 'seat-broadcast', 'seat-connector'],
            array_keys(PluginStatus::resolve(self::NONE)['plugins'])
        );
    }

    public function test_a_connection_not_built_yet_is_coming_soon(): void
    {
        $plugins = ['manager-core' => ['ready' => false] + PluginStatus::PLUGINS['manager-core']] + PluginStatus::PLUGINS;
        $status = PluginStatus::resolve(['manager-core' => true] + self::NONE, $plugins);

        $this->assertSame(['red', 'Coming soon'], [$status['hub']['state'], $status['hub']['banner']]);
        $this->assertSame(['red', 'Coming soon'], [$status['features']['mc-pricing']['state'], $status['features']['mc-pricing']['banner']]);
        $this->assertSame(['Coming soon/danger/pulse', 'Installed/success'], self::labels($status['plugins']['manager-core']['badges']));
    }

    public function test_detect_finds_the_role_sources_by_the_tables_the_role_picker_reads(): void
    {
        Sqlite::migrate();

        $found = PluginStatus::detect();
        $this->assertFalse($found['seat-broadcast']);
        $this->assertFalse($found['seat-connector']);
        $this->assertFalse($found['warlof-discord']);
        $this->assertSame(ManagerCoreIntegration::isAvailable(), $found['manager-core']);
        $this->assertFalse($found['hr-manager']);

        // A discord_roles table without the column the picker reads is not a source.
        Schema::create('discord_roles', function (Blueprint $t) {
            $t->id();
        });
        $this->assertFalse(PluginStatus::detect()['seat-broadcast']);

        Schema::table('discord_roles', function (Blueprint $t) {
            $t->string('role_id')->nullable();
        });
        Schema::create('discord_connector_roles', function (Blueprint $t) {
            $t->id();
        });
        $found = PluginStatus::detect();
        $this->assertTrue($found['seat-broadcast']);
        $this->assertFalse($found['seat-connector']);
        $this->assertTrue($found['warlof-discord']);

        // SeAT Connector's linked accounts are what the seller pings read.
        Schema::create('seat_connector_users', function (Blueprint $t) {
            $t->id();
        });
        $this->assertTrue(PluginStatus::detect()['seat-connector']);
    }

    public function test_manager_core_older_than_1_2_0_is_not_one_buyback_works_with(): void
    {
        $this->assertSame('1.2.0', ManagerCoreIntegration::MINIMUM_VERSION);
        foreach (['1.2.0' => true, '1.2.1' => true, '1.10.0' => true, '2.0.0' => true, '1.1.0' => false, '1.1.9' => false, '1.0.3' => false] as $version => $works) {
            $this->assertSame($works, ManagerCoreIntegration::supports($version), $version);
        }
        $this->assertFalse(ManagerCoreIntegration::supports(null), 'a Manager Core that does not say its version');
    }

    public function test_without_manager_core_nothing_reaches_for_it(): void
    {
        $this->assertFalse(ManagerCoreIntegration::isInstalled());
        $this->assertFalse(ManagerCoreIntegration::isAvailable());
        $this->assertFalse(ManagerCoreIntegration::isTooOld());
        $this->assertNull(ManagerCoreIntegration::version());
        $this->assertNull(ManagerCoreIntegration::bridge());
        $this->assertSame('Manager Core is not installed.', ManagerCoreIntegration::unavailableReason());
    }

    /**
     * A Manager Core stand-in can only be declared once per process, so each
     * version is tried in a process of its own.
     */
    public function test_an_installed_manager_core_counts_only_from_1_2_0(): void
    {
        $integration = var_export(realpath(__DIR__ . '/../../src/Integrations/ManagerCoreIntegration.php'), true);
        foreach (['1.1.0' => [false, true], '1.2.0' => [true, false], '1.3.0' => [true, false]] as $version => [$available, $tooOld]) {
            $script = tempnam(sys_get_temp_dir(), 'bbmc');
            file_put_contents($script, "<?php\nnamespace ManagerCore { class ManagerCore { const VERSION = '$version'; } }\n"
                . "namespace ManagerCore\\Services { class PluginBridge {} }\n"
                . "namespace { require $integration; \$i = BuybackManager\\Integrations\\ManagerCoreIntegration::class;\n"
                . "echo json_encode([\$i::isInstalled(), \$i::isAvailable(), \$i::isTooOld(), \$i::version(), \$i::unavailableReason(), \$i::isAvailable() ? 'skip' : \$i::bridge()]); }\n");
            $process = proc_open([PHP_BINARY, $script], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
            $out = stream_get_contents($pipes[1]);
            $err = stream_get_contents($pipes[2]);
            proc_close($process);
            unlink($script);

            $this->assertSame([true, $available, $tooOld, $version,
                $tooOld ? "Manager Core $version is installed, but Buyback Manager needs 1.2.0 or later, so it works without it until Manager Core is updated." : null,
                $available ? 'skip' : null,
            ], json_decode($out, true), "Manager Core $version: $out $err");
        }
    }

    public function test_help_says_why_a_manager_core_too_old_to_use_counts_as_missing(): void
    {
        $status = PluginStatus::resolve(self::NONE);
        $this->assertSame($status, PluginStatus::withManagerCoreNote($status, null));

        $note = 'Manager Core 1.1.0 is installed, but Buyback Manager needs 1.2.0 or later, so it works without it until Manager Core is updated.';
        $old = PluginStatus::withManagerCoreNote($status, $note);
        $this->assertSame($note, $old['plugins']['manager-core']['note']);
        $this->assertSame($note, $old['hub']['note']);
        $this->assertSame('red', $old['hub']['state']);
        $this->assertArrayNotHasKey('note', $old['plugins']['hr-manager']);
    }

    public function test_the_mention_field_names_seat_connector_once_when_both_its_features_find_it(): void
    {
        $prod = PluginStatus::featureBadges(['seat-broadcast' => true, 'seat-connector' => true] + self::NONE);
        $this->assertSame(
            ['SeAT Broadcast: detected/success', 'SeAT Connector: detected/success'],
            self::labels(PluginStatus::combine($prod['role-names'], $prod['member-names'])['badges'])
        );

        $dev = PluginStatus::featureBadges(['seat-broadcast' => true] + self::NONE);
        $this->assertSame(
            ['SeAT Broadcast: detected/success', 'SeAT Connector: not detected/warning'],
            self::labels(PluginStatus::combine($dev['role-names'], $dev['member-names'])['badges'])
        );

        $this->assertSame(['badges' => []], PluginStatus::combine(null, null));
    }
}
