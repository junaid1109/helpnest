<?php

namespace Tests\Unit;

use App\Support\EmailReplyText;
use PHPUnit\Framework\TestCase;

class EmailReplyTextTest extends TestCase
{
    public function test_it_keeps_only_the_new_part_of_a_reply(): void
    {
        $gmail = "Thanks, that fixed it!\r\n\r\nOn Fri, 1 Jan 2027 at 10:00, Acme Support <acme@inbound.helpnest.test> wrote:\r\n> Could you try again?\r\n";
        $outlook = "Still blank for me.\n\n-----Original Message-----\nFrom: Acme Support\nSent: Friday";
        $signature = "See the screenshot.\n--\nUsman Tariq\nNorthwind";

        $this->assertSame('Thanks, that fixed it!', EmailReplyText::clean($gmail));
        $this->assertSame('Still blank for me.', EmailReplyText::clean($outlook));
        $this->assertSame('See the screenshot.', EmailReplyText::clean($signature));
    }

    public function test_quoted_lines_are_dropped_and_the_rest_kept(): void
    {
        $this->assertSame("Yes.\n\nAnd one more thing.", EmailReplyText::clean("> Is it Safari?\nYes.\n\nAnd one more thing."));
    }

    public function test_an_email_that_is_all_quote_is_kept_whole(): void
    {
        $this->assertSame('> forwarded text', EmailReplyText::clean('> forwarded text'));
    }
}
