<?php

namespace Paymenter\Extensions\Others\BloxentTrials;

/** A "no" for the customer. The message is a key of the words. */
class Refused extends \RuntimeException
{
    public function __construct(string $key, public array $with = [])
    {
        parent::__construct($key);
    }
}
