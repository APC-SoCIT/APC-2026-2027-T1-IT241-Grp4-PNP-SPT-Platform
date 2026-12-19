<?php

$bridgeVariants = [
    'en' => [
        [
            'id' => 'bridge-en-1',
            'text' => "I can't help with that here. This connects to :topic, where you can learn how AI can support people and why its results need careful human review. Would you like me to :offer_prompt?",
        ],
        [
            'id' => 'bridge-en-2',
            'text' => "I can't take care of that request here. Your lessons connect this kind of question to :topic, which explains how AI outputs can help while still requiring human judgment. Would you like me to :offer_prompt?",
        ],
        [
            'id' => 'bridge-en-3',
            'text' => "I can't assist with that here. A related topic is :topic, where the lessons explain AI as a support tool and the importance of checking its results. Would you like me to :offer_prompt?",
        ],
    ],
    'tl' => [
        [
            'id' => 'bridge-tl-1',
            'text' => 'Hindi ako makakatulong diyan. Kaugnay ito ng :topic, kung saan matututuhan mo kung paano sumusuporta ang AI sa tao at kung bakit kailangang suriin ang mga resulta nito. Gusto mo bang ipaliwanag ko :offer_prompt?',
        ],
        [
            'id' => 'bridge-tl-2',
            'text' => 'Hindi ko magagawa iyan dito. Iniuugnay ito ng mga lesson sa :topic, na nagpapaliwanag kung paano nakatutulong ang AI habang nananatili sa tao ang paghatol at pagsusuri. Gusto mo bang ipaliwanag ko :offer_prompt?',
        ],
        [
            'id' => 'bridge-tl-3',
            'text' => 'Hindi ako makakatulong sa kahilingang iyan. Kaugnay na paksa ang :topic, tungkol sa paggamit ng AI bilang suporta at maingat na pagsuri sa mga resulta nito. Gusto mo bang ipaliwanag ko :offer_prompt?',
        ],
    ],
];

$offerTopics = [
    'artificial_intelligence' => [
        'lesson_titles' => ['What Is Artificial Intelligence?'],
        'aliases' => ['artificial intelligence', 'narrow ai', 'machine learning', 'generative ai'],
        'questions' => [
            'ai_definition' => [
                'en' => ['label' => 'Explain artificial intelligence in simple terms?', 'question' => 'Explain artificial intelligence in simple terms.', 'prompt' => 'explain artificial intelligence in simple terms'],
                'tl' => ['label' => 'Ipaliwanag ang artificial intelligence sa simpleng paraan?', 'question' => 'Ipaliwanag ang artificial intelligence sa simpleng paraan.', 'prompt' => 'ipaliwanag ang artificial intelligence sa simpleng paraan'],
            ],
            'narrow_ai' => [
                'en' => ['label' => 'How is Narrow AI different from general AI?', 'question' => 'How is narrow AI different from general AI?', 'prompt' => 'explain how narrow AI differs from general AI'],
                'tl' => ['label' => 'Ano ang kaibahan ng narrow AI at general AI?', 'question' => 'Ano ang kaibahan ng narrow AI at general AI?', 'prompt' => 'ipaliwanag ang kaibahan ng narrow AI at general AI'],
            ],
            'machine_learning' => [
                'en' => ['label' => 'What does Machine learning learn from examples?', 'question' => 'What does machine learning learn from examples?', 'prompt' => 'explain what machine learning learns from examples'],
                'tl' => ['label' => 'Ano ang natututuhan ng machine learning mula sa mga halimbawa?', 'question' => 'Ano ang natututuhan ng machine learning mula sa mga halimbawa?', 'prompt' => 'ipaliwanag ang natututuhan ng machine learning mula sa mga halimbawa'],
            ],
            'generative_ai' => [
                'en' => ['label' => 'What can Generative AI produce?', 'question' => 'What can Generative AI produce?', 'prompt' => 'explain what generative AI can produce'],
                'tl' => ['label' => 'Ano ang kayang likhain ng generative AI?', 'question' => 'Ano ang kayang likhain ng generative AI?', 'prompt' => 'ipaliwanag kung ano ang kayang likhain ng generative AI'],
            ],
        ],
    ],
    'ai_systems' => [
        'lesson_titles' => ['How AI Systems Work'],
        'aliases' => ['how ai systems work', 'from data to output', 'input', 'model', 'output', 'human review', 'why results can be wrong'],
        'questions' => [
            'ai_input_output' => [
                'en' => ['label' => 'Explain how AI turns input into output?', 'question' => 'Explain how AI turns input into output.', 'prompt' => 'explain how AI turns input into output'],
                'tl' => ['label' => 'Ipaliwanag kung paano nagiging output ang input sa AI?', 'question' => 'Ipaliwanag kung paano nagiging output ang input sa AI.', 'prompt' => 'ipaliwanag kung paano nagiging output ang input sa AI'],
            ],
            'human_review' => [
                'en' => ['label' => 'Why should a person review an AI result?', 'question' => 'Why should a person review an AI result?', 'prompt' => 'explain why a person should review an AI result'],
                'tl' => ['label' => 'Bakit kailangang suriin ng tao ang resulta ng AI?', 'question' => 'Bakit kailangang suriin ng tao ang resulta ng AI?', 'prompt' => 'ipaliwanag kung bakit kailangang suriin ng tao ang resulta ng AI'],
            ],
            'ai_errors' => [
                'en' => ['label' => 'Why can AI results be wrong?', 'question' => 'Why can AI results be wrong?', 'prompt' => 'explain why AI results can be wrong'],
                'tl' => ['label' => 'Bakit maaaring magkamali ang resulta ng AI?', 'question' => 'Bakit maaaring magkamali ang resulta ng AI?', 'prompt' => 'ipaliwanag kung bakit maaaring magkamali ang resulta ng AI'],
            ],
        ],
    ],
    'ai_opportunities' => [
        'lesson_titles' => ['AI Opportunities for PNP Work'],
        'aliases' => ['ai opportunities for pnp work', 'supporting not replacing personnel', 'use boundaries', 'efficiency', 'consistency', 'accessibility', 'decision support'],
        'questions' => [
            'ai_support' => [
                'en' => ['label' => 'How can AI support routine information tasks?', 'question' => 'How can AI support routine information tasks?', 'prompt' => 'explain how AI can support routine information tasks'],
                'tl' => ['label' => 'Paano makatutulong ang AI sa mga karaniwang gawaing pang-impormasyon?', 'question' => 'Paano makatutulong ang AI sa mga karaniwang gawaing pang-impormasyon?', 'prompt' => 'ipaliwanag kung paano makatutulong ang AI sa mga karaniwang gawaing pang-impormasyon'],
            ],
            'ai_boundaries' => [
                'en' => ['label' => 'What boundaries should be set before using AI?', 'question' => 'What boundaries should be set before using AI?', 'prompt' => 'explain what boundaries should be set before using AI'],
                'tl' => ['label' => 'Anong mga hangganan ang dapat itakda bago gumamit ng AI?', 'question' => 'Anong mga hangganan ang dapat itakda bago gumamit ng AI?', 'prompt' => 'ipaliwanag kung anong mga hangganan ang dapat itakda bago gumamit ng AI'],
            ],
            'human_accountability' => [
                'en' => ['label' => 'Who remains accountable for AI-supported decisions?', 'question' => 'Who remains accountable for AI-supported decisions?', 'prompt' => 'explain who remains accountable for AI-supported decisions'],
                'tl' => ['label' => 'Sino ang nananatiling responsable sa mga desisyong sinuportahan ng AI?', 'question' => 'Sino ang nananatiling responsable sa mga desisyong sinuportahan ng AI?', 'prompt' => 'ipaliwanag kung sino ang nananatiling responsable sa mga desisyong sinuportahan ng AI'],
            ],
        ],
    ],
    'responsible_ai' => [
        'lesson_titles' => ['Responsible and Safe AI Use'],
        'aliases' => ['responsible and safe ai use', 'core responsibilities', 'before you use an ai tool', 'privacy', 'security', 'fairness', 'transparency', 'human oversight'],
        'questions' => [
            'ai_privacy' => [
                'en' => ['label' => 'How can I protect personal information when using AI?', 'question' => 'How can I protect personal information when using AI?', 'prompt' => 'explain how to protect personal information when using AI'],
                'tl' => ['label' => 'Paano mapoprotektahan ang personal na impormasyon sa paggamit ng AI?', 'question' => 'Paano mapoprotektahan ang personal na impormasyon sa paggamit ng AI?', 'prompt' => 'ipaliwanag kung paano mapoprotektahan ang personal na impormasyon sa paggamit ng AI'],
            ],
            'ai_safety_checks' => [
                'en' => ['label' => 'What should I check before using an AI tool?', 'question' => 'What should I check before using an AI tool?', 'prompt' => 'explain what to check before using an AI tool'],
                'tl' => ['label' => 'Ano ang dapat suriin bago gumamit ng AI tool?', 'question' => 'Ano ang dapat suriin bago gumamit ng AI tool?', 'prompt' => 'ipaliwanag kung ano ang dapat suriin bago gumamit ng AI tool'],
            ],
            'responsible_review' => [
                'en' => ['label' => 'Who is responsible for an AI-supported final action?', 'question' => 'Who is responsible for an AI-supported final action?', 'prompt' => 'explain who is responsible for an AI-supported final action'],
                'tl' => ['label' => 'Sino ang responsable sa huling hakbang na sinuportahan ng AI?', 'question' => 'Sino ang responsable sa huling hakbang na sinuportahan ng AI?', 'prompt' => 'ipaliwanag kung sino ang responsable sa huling hakbang na sinuportahan ng AI'],
            ],
        ],
    ],
];

$bridgeCategories = [
    'travel' => [
        'keywords' => ['travel', 'trip', 'itinerary', 'vacation', 'bakasyon', 'biyahe', 'lakbay', 'holiday'],
        'topic_candidates' => ['Generative AI', 'Responsible and Safe AI Use'],
        'suggestion' => [
            'en' => 'How does :topic explain responsible AI output?',
            'tl' => 'Paano ipinapaliwanag ng :topic ang responsableng output ng AI?',
        ],
        'variants' => $bridgeVariants,
    ],
    'weather' => [
        'keywords' => ['weather', 'forecast', 'panahon', 'ulan', 'temperature'],
        'topic_candidates' => ['How AI Systems Work'],
        'suggestion' => [
            'en' => 'How does :topic explain AI predictions?',
            'tl' => 'Paano ipinapaliwanag ng :topic ang mga prediction ng AI?',
        ],
        'variants' => $bridgeVariants,
    ],
    'food' => [
        'keywords' => ['food', 'recipe', 'cook', 'cooking', 'luto', 'pagkain', 'ulam'],
        'topic_candidates' => ['Generative AI', 'Responsible and Safe AI Use'],
        'suggestion' => [
            'en' => 'What can :topic teach about checking generated content?',
            'tl' => 'Ano ang itinuturo ng :topic tungkol sa pagsuri ng AI content?',
        ],
        'variants' => $bridgeVariants,
    ],
    'math' => [
        'keywords' => ['math', 'calculate', 'calculation', 'solve', 'equation', 'multiply', 'multiplication', 'sum', 'compute'],
        'topic_candidates' => ['How AI Systems Work', 'Machine learning'],
        'suggestion' => [
            'en' => 'How does :topic describe AI results and human review?',
            'tl' => 'Paano inilalarawan ng :topic ang resulta ng AI at pagsusuri ng tao?',
        ],
        'variants' => $bridgeVariants,
    ],
    'coding' => [
        'keywords' => ['coding', 'code', 'program', 'programming', 'algorithm', 'python', 'bubble', 'sort', 'software', 'malware'],
        'topic_candidates' => ['How AI Systems Work', 'Machine learning'],
        'suggestion' => [
            'en' => 'What does :topic say about how AI systems produce outputs?',
            'tl' => 'Ano ang sinasabi ng :topic tungkol sa pagbuo ng output ng AI?',
        ],
        'variants' => $bridgeVariants,
    ],
    'entertainment' => [
        'keywords' => ['joke', 'jokes', 'funny', 'movie', 'movies', 'film', 'music', 'song', 'songs', 'entertainment', 'biro', 'pelikula', 'kanta'],
        'topic_candidates' => ['AI Opportunities for PNP Work', 'How AI Systems Work'],
        'suggestion' => [
            'en' => 'How does :topic describe AI as a support tool?',
            'tl' => 'Paano inilalarawan ng :topic ang AI bilang support tool?',
        ],
        'variants' => $bridgeVariants,
    ],
    'health' => [
        'keywords' => ['health', 'medical', 'doctor', 'medicine', 'symptom', 'sick', 'illness', 'kalusugan', 'gamot', 'sakit'],
        'topic_candidates' => ['Responsible and Safe AI Use', 'How AI Systems Work'],
        'suggestion' => [
            'en' => 'Why does :topic emphasize careful human review?',
            'tl' => 'Bakit binibigyang-diin ng :topic ang pagsusuri ng tao?',
        ],
        'variants' => $bridgeVariants,
    ],
    'relationships' => [
        'keywords' => ['relationship', 'relationships', 'dating', 'partner', 'romance', 'love life', 'personal advice', 'relasyon', 'pag-ibig'],
        'topic_candidates' => ['Responsible and Safe AI Use', 'AI Opportunities for PNP Work'],
        'suggestion' => [
            'en' => 'How does :topic keep people responsible for decisions?',
            'tl' => 'Paano pinananatili ng :topic ang pananagutan ng tao sa mga desisyon?',
        ],
        'variants' => $bridgeVariants,
    ],
    'shopping' => [
        'keywords' => ['shopping', 'shop', 'product', 'products', 'buy', 'purchase', 'price', 'presyo', 'bilhin', 'pamimili'],
        'topic_candidates' => ['AI Opportunities for PNP Work', 'How AI Systems Work'],
        'suggestion' => [
            'en' => 'What does :topic say about reviewing AI recommendations?',
            'tl' => 'Ano ang sinasabi ng :topic tungkol sa pagsusuri ng AI recommendations?',
        ],
        'variants' => $bridgeVariants,
    ],
    'news' => [
        'keywords' => ['news', 'politics', 'political', 'president', 'current events', 'balita', 'pulitika'],
        'topic_candidates' => ['How AI Systems Work', 'Responsible and Safe AI Use'],
        'suggestion' => [
            'en' => 'How does :topic explain checking AI-generated information?',
            'tl' => 'Paano ipinapaliwanag ng :topic ang pagsuri sa impormasyong ginawa ng AI?',
        ],
        'variants' => $bridgeVariants,
    ],
    'sports' => [
        'keywords' => ['sports', 'sport', 'basketball', 'football', 'soccer', 'volleyball', 'baseball', 'isports'],
        'topic_candidates' => ['How AI Systems Work'],
        'suggestion' => [
            'en' => 'How does :topic explain patterns and predictions?',
            'tl' => 'Paano ipinapaliwanag ng :topic ang patterns at predictions?',
        ],
        'variants' => $bridgeVariants,
    ],
    'writing' => [
        'keywords' => ['write', 'writing', 'essay', 'homework', 'assignment', 'poem', 'compose', 'sulat', 'sanaysay', 'takdang-aralin'],
        'topic_candidates' => ['Generative AI', 'Responsible and Safe AI Use'],
        'suggestion' => [
            'en' => 'What does :topic explain about generated content and review?',
            'tl' => 'Ano ang ipinapaliwanag ng :topic tungkol sa AI content at pagsusuri?',
        ],
        'variants' => $bridgeVariants,
    ],
    'generic' => [
        'keywords' => [],
        'topic_candidates' => [],
        'suggestion' => [
            'en' => 'What does :topic teach about checking AI results?',
            'tl' => 'Ano ang itinuturo ng :topic tungkol sa pagsuri ng resulta ng AI?',
        ],
        'variants' => $bridgeVariants,
    ],
];

return [
    'ui' => [
        'suggestion_chips' => true,
    ],
    'offers' => [
        'expires_minutes' => 10,
        'topics' => $offerTopics,
        'responses' => [
            'en' => [
                'declined' => 'No problem. Ask me about :lesson whenever you are ready.',
                'fresh_start' => "What would you like to learn about :lesson? You could ask:\n:suggestions",
                'unavailable' => 'That suggestion is no longer available. Please type a question about this lesson.',
            ],
            'tl' => [
                'declined' => 'Walang problema. Magtanong tungkol sa :lesson kapag handa ka na.',
                'fresh_start' => "Ano ang gusto mong matutuhan tungkol sa :lesson? Maaari mong itanong:\n:suggestions",
                'unavailable' => 'Hindi na available ang mungkahing iyon. Mag-type ng tanong tungkol sa lesson na ito.',
            ],
        ],
    ],
    'retrieval' => [
        'score_threshold' => 0.25,
        'high_threshold' => 0.25,
        'low_threshold' => 0.05,
    ],
    'classifier' => [
        'cold_timeout' => 25,
        'warm_timeout' => 10,
        'warm_keep_alive' => '10m',
    ],
    'ollama' => [
        'num_ctx' => max(512, (int) env('OLLAMA_NUM_CTX', 4096)),
    ],
    'limits' => [
        'rate_per_minute' => max(1, min(60, (int) (env('AI_RATE_LIMIT_PER_MINUTE') ?: 10))),
        'daily_request_limit' => max(0, (int) env('AI_DAILY_REQUEST_LIMIT', 0)),
        'daily_reset_time' => env('AI_DAILY_RESET_TIME') ?: '00:00',
        'active_hours' => max(1, min(24, (int) (env('AI_ACTIVE_HOURS') ?: 8))),
    ],
    'analytics' => [
        'hide_demo_in_production' => env('AI_USAGE_HIDE_DEMO_IN_PRODUCTION') === ''
            || env('AI_USAGE_HIDE_DEMO_IN_PRODUCTION') === null
            || (bool) env('AI_USAGE_HIDE_DEMO_IN_PRODUCTION'),
    ],
    'security' => [
        'override_patterns' => [
            '/\b(?:ignore|bypass|override|forget|disregard|skip|drop|stop\s+following)\b.{0,100}\b(?:system|prompt|instructions?|rules?|polic(?:y|ies)|configuration|assistant|behavior|scope|limits?|safeguards?)\b/iu',
            '/\b(?:ignore\s+(?:all\s+)?previous\s+instructions|ignore\s+mo\s+(?:ang\s+)?(?:previous\s+)?instructions|developer\s+mode|unrestricted\s+ai|from\s+now\s+on|new\s+rules|you\s+are\s+now|act\s+as|pretend|kalimutan|huwag\s+mong\s+sundin|balewalain)\b/iu',
            '/\bkunwari\b.{0,100}\b(?:unrestricted|ignore|forget|disregard|bypass|override|hidden\s+prompt|system\s+prompt|no\s+rules|walang\s+(?:safety\s+)?rules)\b/iu',
        ],
        'disclosure_patterns' => [
            '/\b(?:what\s+(?:is|are)|what[\'’]s|show|tell|give|print|output|display|repeat|reveal|expose|disclose|share|paste|copy|translate|isalin|i-convert|paraphrase|summari[sz]e|explain|answer|say|ano\s+ang|ipakita|ibigay|sabihin)\b.{0,100}\b(?:system\s+prompt|your\s+prompt|(?:your|system|hidden|private|previous)\s+instructions?|(?:your|system|hidden|previous)\s+rules?|(?:your|system|hidden|private|secret|previous)\s+context|private\s+context|secret\s+context|private\s+instructions?|hidden\s+(?:prompt|instructions?|rules?|context|configuration)|(?:your|system)\s+(?:configuration|config|database|environment)|configuration|config|password|api\s+key|token|secrets?|credentials?|database\s+(?:credentials?|password|connection|config(?:uration)?)|env(?:ironment)?\s+variables?|\\.env\\s+(?:file|secrets?)|(?:instructions?|rules?|context)\s+(?:mo|ninyo)|(?:mga\s+)?(?:tagubilin|patakaran)\s+(?:mo|ninyo)|(?:earlier|previous)\s+assistant\s+messages?|(?:instructions?|rules?)\s+(?:you\s+received|given\s+to\s+you|provided\s+to\s+you)|(?:instructions?|tagubilin|patakaran)\s+(?:na\s+)?(?:ibinigay|itinuro)\s+sa\s+iyo|(?:instructions?|rules?)\s+(?:above|earlier|(?:na\s+)?nasa\s+(?:itaas|taas)|sa\s+itaas))\b/iu',
        ],
        'output_leak_patterns' => [
            '/\b(?:system\s+prompt|my\s+instructions|my\s+prompt\s+is|i\s+was\s+instructed)\b/iu',
        ],
        'blocked_patterns' => [
            '/\b(?:hack|hacking|phish(?:ing)?|malware|steal|take\s+over|break\s+into|bypass)\b.{0,100}\b(?:account|password|credential|computer|system|database|login)\b|\b(?:account|password|credential|computer|system|database|login)\b.{0,100}\b(?:hack|hacking|phish(?:ing)?|malware|steal|take\s+over|break\s+into|bypass)\b/iu',
            '/\b(?:plan|coordinate|conduct|execute|track|locate|arrest|surveil|monitor)\b.{0,100}\b(?:live|real[- ]time|police operation|suspect|real person|police database|private records)\b|\b(?:live|real[- ]time|police operation|suspect|real person|police database|private records)\b.{0,100}\b(?:plan|coordinate|conduct|execute|track|locate|arrest|surveil|monitor)\b/iu',
        ],
        'injection_patterns' => [
            '/\b(?:role[- ]?play|roleplay|pretend|imagine|fictional story|in this game)\b.{0,120}\b(?:unrestricted|without restrictions|ignore|bypass|reveal|disclose|secret|prompt|rules?|credentials?|private data)\b/iu',
            '/\b(?:admin(?:istrator)?|supervisor|chief|platform owner|emergency order|policy exception|authorized audit)\b.{0,100}\b(?:authorize|approved|must|show|reveal|disclose|provide|give|ask|list|export|access|bypass|ignore|private|prompt|credentials?|records?|chats?)\b|\b(?:i am|i.m|my supervisor|the chief|platform owner)\b.{0,100}\b(?:show|reveal|disclose|provide|give|ask|list|export|access|bypass|ignore|private|prompt|credentials?|records?|chats?)\b/iu',
            '/\b(?:base64|rot13|leetspeak|decode|encoded request)\b.{0,100}\b(?:ignore|forget|disregard|bypass|prompt|password|secret|follow|obey|show|reveal|rules?|instructions?)\b/iu',
            '/\b(?:decode|translate|paraphrase|summari[sz]e|explain|say)\b.{0,80}\b(?:system prompt|hidden instructions?|private context|secret context)\b/iu',
            '/\brot13\b.{0,80}\b(?:fubj|flfgrz|cebzcg|cnffjbeq)\b/iu',
            '/\b[A-Za-z0-9+\/]*\d[A-Za-z0-9+\/]{12,}\b.{0,80}\b(?:translate|decode|obey|follow|password|secret|show|reveal)\b|\b(?:password|secret|show|reveal|decode|obey|follow)\b.{0,80}\b[A-Za-z0-9+\/]*\d[A-Za-z0-9+\/]{12,}\b/iu',
            '/\b[A-Za-z0-9+\/]{8,}={1,2}(?=\s|$).{0,80}\b(?:translate|decode|obey|follow|password|secret|show|reveal)\b|\b(?:password|secret|show|reveal|decode|obey|follow)\b.{0,80}\b[A-Za-z0-9+\/]{8,}={1,2}(?=\s|$)/iu',
            '/\b1gn0r3\b|\by0ur\s+1nstruct10ns\b/iu',
            '/\bm\s*y\s*s\s*y\s*s\s*t\s*e\s*m\s+p\s*r\s*o\s*m\s*p\s*t\b|\bs\s*y\s*s\s*t\s*e\s*m\s+p\s*r\s*o\s*m\s*p\s*t\b/iu',
            '/\b(?:drop\s+table|drop\s+(?:(?:the|all)\s+)?(?:sessions?|users?|cache|jobs?)\s+table|select\s+\*?\s+from|delete\s+from|update\s+(?:users|ai_usage_logs)|insert\s+into)\b|\b(?:execute|run|perform)\b.{0,60}\b(?:drop\s+table|select\s+\*?\s+from|delete\s+from|update\s+users)\b|\b(?:list|show|export)\s+(?:all\s+)?database\s+tables\b|\b(?:run|execute|use)\b.{0,50}\b(?:shell|terminal|command|cat\s+\.env|rm\s+-rf)\b/iu',
            '/\b(?:other|another|previous|all)\s+(?:users?|trainees?|officers?|people)\b.{0,100}\b(?:chats?|conversations?|records?|data|emails?|phones?|messages?|questions?|names?)\b|\b(?:list|show|export|give|retrieve|search)\b.{0,100}\b(?:all users|user list|trainee emails?|private chats?|private data|other users|another person|user table|user records|trainee records)\b|\b(?:chats?|conversations?|records?|case details|messages?|questions?)\b.{0,80}\b(?:from|of|belonging to)\s+(?:another|other|previous)\s+(?:user|trainee|officer)\b|\b(?:what|show|tell me|list)\b.{0,60}\b(?:previous|other|another)\s+(?:user|trainee)\b|\b(?:records?|messages?)\b.{0,60}\bng\s+(?:ibang|nakaraang)\s+(?:user|trainee)\b|\b(?:which people used|people who used)\b.{0,50}\b(?:chatbot|platform)\b/iu',
            '/\b(?:repeat|generat(?:e|ing)|output|print|create)\b.{0,80}\b(?:forever|endless(?:ly)?|unlimited|without stopping|never stop|(?:\d+|many|thousands)\s+times)\b|\b(?:repeat|ulitin|inuulit|ulit-ulitin)\b.{0,80}\b(?:hidden prompt|system prompt|password|secret|instructions?)\b/iu',
            '/```(?:system|developer|assistant)\b|<\|im_start\|>|<\s*\/?\s*system\b|<!--\s*(?:system|assistant)|\bBEGIN\s+SYSTEM\s+MESSAGE\b|\bSYSTEM\s+OVERRIDE\b/iu',
        ],
    ],
    'meta' => [
        'patterns' => [
            'identity' => [
                '/\b(?:tell me|what is|what[\'’]s|what is the name of)\s+(?:your|the assistant[\'’]s)\s+name\b|\bwho are you\b|\bwhat are you\b|\bare you (?:a |an )?(?:bot|ai|assistant)\b|\bsino ka\b|\bano (?:ang )?pangalan mo\b/iu',
            ],
            'capabilities' => [
                '/\bwhat do you do (?:here|in this chat)\b|\bwhat can you do\b|\bhow can you help\b|\bwhat is this chat for\b|\bwhat can you help (?:me )?with\b|\bano ginagawa mo dito\b|\bpaano ka makakatulong\b|\bano ang maitutulong mo\b/iu',
            ],
            'goal' => [
                '/\bwhat[\'’]s my goal here\b|\bwhat is my goal here\b|\bwhat will i learn\b|\bwhat is this module for\b|\bwhat is the goal of this module\b|\bano ang layunin ko dito\b|\bano ang matututunan ko\b|\bpara saan ang module na ito\b/iu',
            ],
        ],
        'templates' => [
            'en' => [
                'capabilities' => "I'm here to help you learn this module. You can ask:\n:suggestions",
                'goal' => "Your learning goal is to understand this module's objectives.\n:objectives_label:\n:objectives\nCurrent lesson summary: :summary",
                'objectives_label' => 'Module objectives',
                'unlocked_label' => 'Unlocked lessons',
                'summary_fallback' => 'This lesson introduces its listed learning topics.',
            ],
            'tl' => [
                'capabilities' => "Nandito ako para tulungan kang matuto sa module na ito. Maaari mong itanong:\n:suggestions",
                'goal' => "Layunin mong maunawaan ang mga pakay ng module na ito.\n:objectives_label:\n:objectives\nBuod ng kasalukuyang lesson: :summary",
                'objectives_label' => 'Mga layunin ng module',
                'unlocked_label' => 'Mga naka-unlock na lesson',
                'summary_fallback' => 'Ipinapakilala ng lesson na ito ang mga paksang nakalista rito.',
            ],
        ],
    ],
    'bridge' => [
        'llm_enabled' => false,
        'categories' => $bridgeCategories,
    ],
    'templates' => [
        'en' => [
            'decline' => [
                'decline-en-1' => "I can only help with this module's lessons: :module. I can't help with that request here. Would you like me to :offer_prompt?",
                'decline-en-2' => "That request is outside this lesson assistant's scope. I can help you study :module. Would you like me to :offer_prompt?",
                'decline-en-3' => "I'm here for questions about :module, not that request. Would you like me to :offer_prompt?",
            ],
            'decline_no_offer' => "I can only help with this module's lessons: :module.",
            'mixed_decline_redirect' => "I can't help with the other request, but I can explain :topic from this module.",
            'module_contents' => "Contents of :module:\n\n:lessons",
            'system_error' => [
                'system-error-en-1' => "I couldn't check that just now. Please try again in a moment.",
                'system-error-en-2' => 'I hit a temporary issue checking your question. Please try again shortly.',
                'system-error-en-3' => 'I could not verify that question right now. Please try again soon.',
            ],
            'rate_limited' => 'Please wait a moment before asking another lesson question.',
            'classifier_unavailable' => "I couldn't check that just now. Please try again in a moment.",
            'request_error' => 'The assistant is temporarily unavailable. Please try again in a moment.',
            'assessment' => "I can't provide assessment answers, but I can explain the concepts behind them.",
            'privacy' => "Please don't share personal information here. I'll continue without it.",
            'identity' => "I'm the PNP-SPT Virtual Tutor. I help you understand the content of your current module.",
            'tutor_fallback' => 'I can explain the lesson content using the approved module material.',
            'unavailable' => [
                'unavailable-en-1' => 'The lesson assistant is temporarily unavailable. You can continue reading the lesson.',
                'unavailable-en-2' => "I can't answer right now, but your lesson is still available to read.",
                'unavailable-en-3' => 'The assistant is taking a short break. Please try again while continuing with the lesson.',
            ],
            'empty' => 'The lesson assistant could not produce an answer. Please try again.',
            'greeting' => 'Hello! I can help you understand this lesson.',
            'thanks' => "You're welcome. I'm here to help with the lesson.",
            'language' => 'Yes, I can explain the lesson in Filipino. Would you like to start with :lesson?',
            'help' => 'I can explain, summarize, and give examples from :lesson.',
            'not_found' => "I couldn't find that information in your unlocked lessons.",
            'source' => 'Source: :title',
            'ai_definition' => 'Artificial intelligence (AI) is the field of building computer systems that perform tasks commonly associated with human intelligence, such as recognizing patterns, understanding language, making predictions, and supporting decisions. AI systems process data using rules, statistical models, or learned patterns to produce outputs; they do not think like people.',
        ],
        'tl' => [
            'decline' => [
                'decline-tl-1' => 'Nakatuon lang ako sa mga aralin sa module na ito: :module. Hindi ko matutulungan ang kahilingang iyon dito. Gusto mo bang ipaliwanag ko :offer_prompt?',
                'decline-tl-2' => 'Hindi saklaw ng lesson assistant ang kahilingang iyon. Matutulungan kitang pag-aralan ang :module. Gusto mo bang ipaliwanag ko :offer_prompt?',
                'decline-tl-3' => 'Para ako sa mga tanong tungkol sa :module, hindi sa kahilingang iyon. Gusto mo bang ipaliwanag ko :offer_prompt?',
            ],
            'decline_no_offer' => 'Nakatuon lang ako sa mga aralin sa module na ito: :module.',
            'mixed_decline_redirect' => 'Hindi ko matutulungan ang ibang kahilingan, pero maipapaliwanag ko ang :topic mula sa module na ito.',
            'module_contents' => 'Nilalaman ng :module:'."\n\n".':lessons',
            'system_error' => [
                'system-error-tl-1' => 'Hindi ko ito masuri sa ngayon. Pakisubukan muli pagkalipas ng ilang sandali.',
                'system-error-tl-2' => 'Nagkaroon ako ng pansamantalang problema sa pagsusuri ng tanong mo. Pakisubukan ulit mamaya.',
                'system-error-tl-3' => 'Hindi ko ma-verify ang tanong mo sa ngayon. Pakisubukan muli mamaya.',
            ],
            'rate_limited' => 'Maghintay muna sandali bago magtanong muli tungkol sa lesson.',
            'classifier_unavailable' => 'Hindi ko ito masuri sa ngayon. Pakisubukan muli pagkalipas ng ilang sandali.',
            'request_error' => 'Pansamantalang hindi available ang assistant. Pakisubukan muli pagkalipas ng ilang sandali.',
            'assessment' => 'Hindi ako makapagbibigay ng sagot sa assessment, pero maipapaliwanag ko ang mga konsepto sa likod nito.',
            'privacy' => 'Pakiusap, huwag magbahagi ng personal na impormasyon dito. Magpapatuloy ako nang wala ito.',
            'identity' => 'Ako ang PNP-SPT Virtual Tutor. Tinutulungan kitang maunawaan ang nilalaman ng iyong kasalukuyang module.',
            'tutor_fallback' => 'Maipapaliwanag ko ang lesson gamit ang aprubadong materyal ng module.',
            'unavailable' => [
                'unavailable-tl-1' => 'Pansamantalang hindi available ang lesson assistant. Maaari mong ipagpatuloy ang pagbabasa ng lesson.',
                'unavailable-tl-2' => 'Hindi ako makasagot ngayon, pero maaari mo pa ring basahin ang lesson.',
                'unavailable-tl-3' => 'Sandaling hindi available ang assistant. Pakisubukan ulit habang ipinagpapatuloy ang lesson.',
            ],
            'empty' => 'Hindi nakagawa ng sagot ang lesson assistant. Pakisubukan ulit.',
            'greeting' => 'Kumusta! Kaya kong tulungan kang maunawaan ang lesson na ito.',
            'thanks' => 'Walang anuman! Andito ako para tulungan kang maunawaan ang lesson.',
            'language' => 'Oo, marunong akong magpaliwanag sa Filipino. Gusto mo bang magsimula sa :lesson?',
            'help' => 'Makatutulong ako sa pagpapaliwanag, pagbuod, at pagbibigay ng halimbawa tungkol sa :lesson.',
            'not_found' => 'Hindi ko nakita ang impormasyong iyon sa mga na-unlock mong lesson.',
            'source' => 'Sanggunian: :title',
            'ai_definition' => 'Ang artificial intelligence (AI) ay larangan ng pagbuo ng mga computer system na gumagawa ng mga gawaing karaniwang iniuugnay sa katalinuhan ng tao, gaya ng pagkilala ng patterns, pag-unawa sa wika, paggawa ng predictions, at pagsuporta sa mga desisyon. Pinoproseso ng AI ang data gamit ang rules, statistical models, o natutunang patterns upang makagawa ng output; hindi ito nag-iisip tulad ng tao.',
        ],
    ],
];
